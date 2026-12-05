<?php

namespace Tests\Feature\DayClose;

use App\Livewire\Shop\DayClose\SessionHistory;
use App\Models\DailySession;
use App\Models\User;
use App\Services\DayClose\DailySessionService;
use App\Services\DayClose\ExpenseService;
use App\Services\DayClose\OwnerWithdrawalService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The Session History drawer says where every channel's money went. */
class HistoryDetailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_closed_day_shows_settlement_channels_and_entries(): void
    {
        $u = uniqid();
        $now = now();
        $shopId = DB::table('shops')->insertGetId([
            'name' => "History Test $u", 'code' => 'H' . substr($u, -8), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $manager = User::forceCreate([
            'name' => 'History Tester', 'email' => "history$u@example.test", 'password' => 'x',
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $shopId,
        ]);
        $session = DailySession::forceCreate([
            'shop_id' => $shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 10000, 'opened_by' => $manager->id, 'opened_at' => $now,
        ]);
        $categoryId = DB::table('expense_categories')->insertGetId([
            'name' => "Power $u", 'applies_to' => 'both', 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $saleId = DB::table('sales')->insertGetId([
            'sale_number' => "H-$u", 'shop_id' => $shopId, 'sold_by' => $manager->id, 'sale_date' => $now,
            'subtotal' => 100000, 'total' => 100000, 'payment_method' => 'cash', 'type' => 'individual_items', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['cash' => 60000, 'mobile_money' => 40000] as $method => $amount) {
            DB::table('sale_payments')->insert(['sale_id' => $saleId, 'payment_method' => $method, 'amount' => $amount, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->actingAs($manager);
        app(ExpenseService::class)->addExpense($session, [
            'expense_category_id' => $categoryId, 'amount' => 7000, 'description' => 'Token',
            'payment_method' => 'mobile_money', 'receipt_reference' => 'EL-88',
        ], $manager);
        app(OwnerWithdrawalService::class)->recordWithdrawal($session, ['amount' => 5000, 'reason' => 'Family', 'method' => 'mobile_money', 'momo_reference' => 'TX9'], $manager);

        // 70,000 expected in the drawer, 68,000 counted. MoMo: 40,000 in, 12,000 out,
        // so 28,000 is expected and 25,000 is passed on
        app(DailySessionService::class)->closeSession($session, [
            'actual_cash_counted' => 68000, 'momo_settled' => 25000, 'momo_settled_ref' => 'ST-1',
        ], $manager);

        $component = Livewire::test(SessionHistory::class)->call('toggleExpand', $session->id);
        $detail = $component->viewData('detail');

        $this->assertSame(['Cash', 70000, 68000, -2000], array_values(array_slice($detail['check'][0], 0, 4)));
        $this->assertSame(['Mobile money', 28000, 25000, -3000], array_values(array_slice($detail['check'][1], 0, 4)));
        $this->assertSame(60000, $detail['flows']['net']['cash']);   // the shortage is not money paid out
        $this->assertSame(28000, $detail['flows']['net']['momo']);   // 40,000 - 7,000 - 5,000
        $this->assertFalse($detail['changed']);

        $component->assertSee('Cash short')
            ->assertSee('Mobile money: 3,000 less settled than expected.')
            ->assertSee('ST-1')->assertSee('Receipt EL-88')->assertSee('Reference TX9')
            ->assertSee('Cash shortage')
            ->assertSee('1 · 7,000 RWF');                             // expenses without the shortage
    }
}
