<?php

namespace Tests\Feature\Credit;

use App\Livewire\Owner\Customers\CustomerList;
use App\Livewire\Shop\CreditRepayments;
use App\Livewire\Shop\Sales\UnifiedPos;
use App\Livewire\Shop\Sales\WarehouseSale;
use App\Models\Customer;
use App\Models\CustomerShopBalance;
use App\Models\User;
use App\Services\Sales\OpeningCreditService;
use App\Services\Sales\SaleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Every shop has its own customers. Runs on smart_inventory_test only.
 */
class CustomersPerShopTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopA;
    private int $shopB;
    private User $owner;
    private User $managerA;
    private string $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $this->shopA = $this->shop("Shop A $u", 'CA' . substr($u, -7));
        $this->shopB = $this->shop("Shop B $u", 'CB' . substr($u, -7));
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => "o$u@example.test", 'password' => bcrypt('x'), 'role' => 'owner', 'is_active' => true]);
        $this->managerA = User::forceCreate([
            'name' => 'Manager A', 'email' => "a$u@example.test", 'password' => bcrypt('x'), 'is_active' => true,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopA,
        ]);
        $this->phone = '0788' . random_int(100000, 999999);
    }

    private function shop(string $name, string $code): int
    {
        $now = now()->toDateTimeString();

        return DB::table('shops')->insertGetId(['name' => $name, 'code' => $code, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function customer(?int $shopId, string $name, ?string $phone = null, int $owed = 0): Customer
    {
        return Customer::forceCreate([
            'name' => $name, 'phone' => $phone ?? '0788' . random_int(100000, 999999),
            'registered_by' => $this->owner->id, 'shop_id' => $shopId,
            'total_credit_given' => $owed, 'total_repaid' => 0, 'outstanding_balance' => $owed,
        ]);
    }

    public function test_checkout_lists_and_picks_only_this_shops_customers(): void
    {
        $mine   = $this->customer($this->shopA, 'Zed Mine');
        $theirs = $this->customer($this->shopB, 'Zed Theirs');
        $nobody = $this->customer(null, 'Zed Nobody');

        $this->actingAs($this->managerA);
        $this->assertSame([$mine->id], Customer::search('Zed', $this->shopA)->pluck('id')->all());

        foreach ([[UnifiedPos::class, 'selectedCustomerId'], [WarehouseSale::class, 'customerId']] as [$page, $property]) {
            $component = app($page);
            $component->shopId = $this->shopA;

            $component->customerSearch = 'Zed';
            $component->updatedCustomerSearch();
            $this->assertSame([$mine->id], array_column($component->customerResults, 'id'), $page);

            $component->selectCustomer($theirs->id);
            $component->selectCustomer($nobody->id);
            $this->assertNull($component->$property, $page);
        }
    }

    public function test_a_sale_refuses_another_shops_customer(): void
    {
        $theirs = $this->customer($this->shopB, 'Theirs');

        foreach (['createSale', 'createMixedSale', 'createWarehouseSale'] as $method) {
            try {
                app(SaleService::class)->$method(['shop_id' => $this->shopA, 'items' => [], 'customer_id' => $theirs->id]);
                $this->fail("$method accepted another shop's customer");
            } catch (\DomainException $e) {
                $this->assertStringContainsString('another shop', $e->getMessage());
            }
        }
    }

    public function test_the_same_phone_is_a_separate_customer_at_each_shop(): void
    {
        $this->customer($this->shopA, 'Aline', $this->phone);

        $page = Livewire::actingAs($this->owner)->test(CustomerList::class)->call('openCreate')
            ->set('form_name', 'Aline')->set('form_phone', '+250 ' . substr($this->phone, 1));

        $page->call('save')->assertHasErrors('form_shop_id');
        $page->set('form_shop_id', $this->shopA)->call('save')->assertHasErrors('form_phone');
        $page->set('form_shop_id', $this->shopB)->call('save')->assertHasNoErrors();

        $this->assertSame(2, Customer::where('phone', $this->phone)->count());
    }

    public function test_a_customer_with_history_cannot_be_moved(): void
    {
        $customer = $this->customer($this->shopA, 'Settled');
        DB::table('customer_shop_balances')->insert(['customer_id' => $customer->id, 'shop_id' => $this->shopA]);

        Livewire::actingAs($this->owner)->test(CustomerList::class)
            ->call('openEdit', $customer->id)->set('form_shop_id', $this->shopB)->call('save')
            ->assertHasErrors('form_shop_id');

        $this->assertSame($this->shopA, $customer->fresh()->shop_id);
    }

    public function test_old_credit_opens_an_account_at_the_lending_shop(): void
    {
        $atA = $this->customer($this->shopA, 'Eric', $this->phone);

        $entry = app(OpeningCreditService::class)->record(
            ['phone' => $this->phone, 'name' => '', 'shop' => $this->shopB, 'amount' => 5000], $this->owner
        );

        $this->assertNotSame($atA->id, $entry->customer_id);
        $this->assertSame('Eric', $entry->customer->name);
        $this->assertSame($this->shopB, $entry->customer->shop_id);
        $this->assertSame(0, $atA->fresh()->outstanding_balance);
    }

    public function test_repayment_history_is_this_shops_only(): void
    {
        $customer = $this->customer($this->shopA, 'History');
        foreach ([$this->shopA => 1000, $this->shopB => 9000] as $shop => $amount) {
            DB::table('credit_repayments')->insert([
                'customer_id' => $customer->id, 'shop_id' => $shop, 'amount' => $amount, 'payment_method' => 'cash',
                'recorded_by' => $this->owner->id, 'repayment_date' => now()->subMinutes($shop), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($this->managerA);
        $page = app(CreditRepayments::class);
        $page->selectedCustomerId = $customer->id;

        $this->assertSame([1000], $page->getRepaymentHistoryProperty()->pluck('amount')->map(fn ($a) => (int) $a)->all());
    }

    public function test_migration_splits_a_shared_customer_into_one_account_per_shop(): void
    {
        // As things were: one record, registered at A, owing both shops
        $customer = $this->customer($this->shopA, 'Shared', $this->phone, 30000);
        foreach ([$this->shopA => 10000, $this->shopB => 20000] as $shop => $owed) {
            DB::table('customer_shop_balances')->insert([
                'customer_id' => $customer->id, 'shop_id' => $shop,
                'total_credit_given' => $owed, 'outstanding_balance' => $owed, 'last_credit_at' => now(),
            ]);
        }
        DB::table('credit_repayments')->insert([
            'customer_id' => $customer->id, 'shop_id' => $this->shopB, 'amount' => 500, 'payment_method' => 'cash',
            'recorded_by' => $this->owner->id, 'repayment_date' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $untouched = $this->customer(null, 'Nobody');

        $migration = require database_path('migrations/2026_12_16_000001_customers_belong_to_a_shop.php');
        $migration->split();
        $migration->split(); // running it again changes nothing

        $accounts = Customer::where('phone', $this->phone)->get()->keyBy('shop_id');
        $this->assertCount(2, $accounts);
        $this->assertSame($customer->id, $accounts[$this->shopA]->id);
        $this->assertSame(10000, $accounts[$this->shopA]->outstanding_balance);
        $this->assertSame(20000, $accounts[$this->shopB]->outstanding_balance);
        $this->assertSame(20000, (int) CustomerShopBalance::where('customer_id', $accounts[$this->shopB]->id)->sum('outstanding_balance'));
        $this->assertSame(1, DB::table('credit_repayments')->where('customer_id', $accounts[$this->shopB]->id)->count());
        $this->assertNull($untouched->fresh()->shop_id);
    }
}
