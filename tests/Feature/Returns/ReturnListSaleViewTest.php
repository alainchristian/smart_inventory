<?php

namespace Tests\Feature\Returns;

use App\Livewire\Shop\Returns\ReturnList;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Each shop lists only its own returns; a return's sale opens with that day's sales. */
class ReturnListSaleViewTest extends TestCase
{
    use DatabaseTransactions;

    private array $shop = [];
    private array $mgr = [];
    private array $sale = [];
    private array $ret = [];
    private User $owner;
    private string $u;

    protected function setUp(): void
    {
        parent::setUp();
        $this->u = uniqid();
        foreach (['a', 'b'] as $k) {
            $this->shop[$k] = DB::table('shops')->insertGetId(['name' => "S$k {$this->u}", 'code' => strtoupper($k) . substr($this->u, -7), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $this->mgr[$k] = User::forceCreate(['name' => "M$k", 'email' => "$k{$this->u}@example.test", 'password' => 'x', 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shop[$k], 'is_active' => true, 'must_change_password' => false]);
            \App\Models\DailySession::forceCreate(['shop_id' => $this->shop[$k], 'session_date' => business_today()->toDateString(), 'status' => 'open', 'opening_balance' => 0, 'opened_by' => $this->mgr[$k]->id, 'opened_at' => now()]);
            foreach ([1, 2] as $n) {
                $this->sale[$k][$n] = DB::table('sales')->insertGetId(['sale_number' => "SV-$k$n-{$this->u}", 'shop_id' => $this->shop[$k], 'sold_by' => $this->mgr[$k]->id, 'sale_date' => now(), 'subtotal' => 1000 * $n, 'total' => 1000 * $n, 'payment_method' => 'cash', 'type' => 'individual_items', 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->ret[$k] = DB::table('returns')->insertGetId([
                'return_number' => "RR-$k-{$this->u}", 'shop_id' => $this->shop[$k], 'sale_id' => $this->sale[$k][1], 'reason' => 'defective', 'refund_amount' => 1000,
                'requested_refund' => 1000, 'refund_method' => 'cash', 'is_exchange' => false, 'processed_by' => $this->mgr[$k]->id, 'processed_at' => now(),
                'effects_applied_at' => now(), 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->owner = User::forceCreate(['name' => 'O', 'email' => "o{$this->u}@example.test", 'password' => 'x', 'role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
    }

    public function test_every_shop_lists_only_its_own_returns(): void
    {
        foreach (['a' => 'b', 'b' => 'a'] as $mine => $other) {
            $this->actingAs($this->mgr[$mine]);
            $nums = Livewire::test(ReturnList::class)->viewData('returns')->pluck('return_number')->all();
            $this->assertContains("RR-$mine-{$this->u}", $nums);
            $this->assertNotContains("RR-$other-{$this->u}", $nums);
        }
        $this->actingAs($this->owner);
        $nums = Livewire::test(ReturnList::class)->viewData('returns')->pluck('return_number')->all();
        $this->assertContains("RR-a-{$this->u}", $nums);
        $this->assertContains("RR-b-{$this->u}", $nums);
    }

    public function test_sale_number_is_searchable_and_opens_the_days_sales_of_that_shop(): void
    {
        $this->actingAs($this->mgr['a']);
        $c = Livewire::test(ReturnList::class)->set('search', "SV-a1-{$this->u}");
        $this->assertSame(["RR-a-{$this->u}"], $c->viewData('returns')->pluck('return_number')->all());

        $c = Livewire::test(ReturnList::class)->call('openSale', $this->sale['a'][1]);
        $this->assertSame($this->sale['a'][1], $c->viewData('saleView')->id);
        $this->assertEqualsCanonicalizing([$this->sale['a'][1], $this->sale['a'][2]], $c->viewData('daySales')->pluck('id')->all());
        $this->assertSame(["RR-a-{$this->u}"], $c->viewData('saleReturns')->pluck('return_number')->all());
        $c->assertSee("SV-a2-{$this->u}")->assertDontSee("SV-b1-{$this->u}");
    }

    public function test_a_manager_cannot_open_another_shops_sale(): void
    {
        $this->actingAs($this->mgr['a']);
        Livewire::test(ReturnList::class)->call('openSale', $this->sale['b'][1])->assertForbidden();
    }
}
