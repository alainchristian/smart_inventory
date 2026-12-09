<?php

namespace Tests\Feature\Returns;

use App\Livewire\Shop\Returns\ProcessReturn;
use App\Models\DailySession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Finding the sale for a return only ever shows the signed-in shop's sales. */
class ReturnSaleSearchScopeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_search_and_quick_lists_show_only_own_shop(): void
    {
        $u = uniqid();
        $mk = fn ($n) => DB::table('shops')->insertGetId(['name' => "$n $u", 'code' => $n . substr($u, -7), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        [$a, $b] = [$mk('A'), $mk('B')];
        $mgr = User::forceCreate(['name' => 'M', 'email' => "m$u@example.test", 'password' => 'x', 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $a, 'is_active' => true, 'must_change_password' => false]);
        DailySession::forceCreate(['shop_id' => $a, 'session_date' => business_today()->toDateString(), 'status' => 'open', 'opening_balance' => 0, 'opened_by' => $mgr->id, 'opened_at' => now()]);
        foreach ([[$a, "ZZ-A-$u"], [$b, "ZZ-B-$u"]] as [$shop, $no]) {
            DB::table('sales')->insert(['sale_number' => $no, 'shop_id' => $shop, 'sold_by' => $mgr->id, 'sale_date' => now(), 'subtotal' => 1000, 'total' => 1000,
                'payment_method' => 'cash', 'type' => 'individual_items', 'customer_name' => 'Same Customer', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($mgr);
        $c = Livewire::test(ProcessReturn::class)->set('saleSearch', 'ZZ-')->call('searchSales');
        $this->assertSame(["ZZ-A-$u"], array_column($c->get('saleSearchResults'), 'sale_number'));
        $c->set('saleSearch', 'Same Customer')->call('searchSales');
        $this->assertSame(["ZZ-A-$u"], array_column($c->get('saleSearchResults'), 'sale_number'));
        $c->call('loadSalesByPeriod', 'today');
        $this->assertSame(["ZZ-A-$u"], array_column($c->get('saleSearchResults'), 'sale_number'));
    }
}
