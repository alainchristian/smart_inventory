<?php

namespace Tests\Feature\Sales;

use App\Livewire\Shop\Sales\UnifiedPos;
use App\Models\Customer;
use App\Models\DailySession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** "+ New" customer at the checkout: it saves, or it says why it didn't. */
class NewCustomerAtCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_new_customer_is_saved_and_every_refusal_is_shown(): void
    {
        $u   = uniqid();
        $now = now()->toDateTimeString();
        $shop = DB::table('shops')->insertGetId(['name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $seller = User::forceCreate([
            'name' => 'Seller', 'email' => "nc$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $shop,
        ]);
        DailySession::forceCreate([
            'shop_id' => $shop, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $seller->id, 'opened_at' => now(),
        ]);

        $pos = Livewire::actingAs($seller)->test(UnifiedPos::class)->call('showCreateCustomerForm');

        $pos->set('newCustomerName', 'Jane Buyer')->set('newCustomerPhone', '0788')->call('saveNewCustomer')
            ->assertHasErrors('newCustomerPhone')->assertDispatched('notification');

        $pos->set('newCustomerPhone', '+250 788 111 222')->call('saveNewCustomer')
            ->assertHasNoErrors()->assertSet('selectedCustomerName', 'Jane Buyer');
        $this->assertSame(1, Customer::where('shop_id', $shop)->where('phone', '0788111222')->count());

        $pos->call('clearCustomer')->call('showCreateCustomerForm')
            ->set('newCustomerName', 'Someone Else')->set('newCustomerPhone', '0788111222')->call('saveNewCustomer')
            ->assertHasErrors('newCustomerPhone');
        $this->assertStringContainsString('already registered at this shop as Jane Buyer', $pos->errors()->first('newCustomerPhone'));
    }
}
