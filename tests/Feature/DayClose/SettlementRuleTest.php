<?php

namespace Tests\Feature\DayClose;

use App\Livewire\Shop\DayClose\CloseWizard;
use App\Models\DailySession;
use App\Models\User;
use App\Services\DayClose\ExpenseService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Non-cash settlement is what came in on a channel less what was paid out of it. */
class SettlementRuleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_closing_screen_expects_what_is_left_on_momo(): void
    {
        $u = uniqid();
        $now = now();
        $shopId = DB::table('shops')->insertGetId([
            'name' => "Settle Test $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $manager = User::forceCreate([
            'name' => 'Settle Tester', 'email' => "settle$u@example.test", 'password' => 'x',
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $shopId,
        ]);
        $session = DailySession::forceCreate([
            'shop_id' => $shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $manager->id, 'opened_at' => $now,
        ]);
        $categoryId = DB::table('expense_categories')->insertGetId([
            'name' => "Fees $u", 'applies_to' => 'both', 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $saleId = DB::table('sales')->insertGetId([
            'sale_number' => "S-$u", 'shop_id' => $shopId, 'sold_by' => $manager->id, 'sale_date' => $now,
            'subtotal' => 40000, 'total' => 40000, 'payment_method' => 'mobile_money', 'type' => 'individual_items', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('sale_payments')->insert(['sale_id' => $saleId, 'payment_method' => 'mobile_money', 'amount' => 40000, 'created_at' => $now, 'updated_at' => $now]);
        $this->actingAs($manager);

        $pay = fn (int $amount) => app(ExpenseService::class)->addExpense($session, [
            'expense_category_id' => $categoryId, 'amount' => $amount, 'description' => 'Fee', 'payment_method' => 'mobile_money',
        ], $manager);
        $pay(7000);

        $wizard = Livewire::test(CloseWizard::class)->assertSet('momoSettled', 33000);

        // Added while closing: the untouched pre-fill follows
        $pay(3000);
        $wizard->dispatch('expense-added')->assertSet('momoSettled', 30000);

        // The matching amount needs no explanation; another one does
        $wizard->set('currentStep', 4)->set('actualCashCounted', '0')
            ->call('openConfirm')->assertHasNoErrors()->assertSet('showConfirm', true)
            ->set('showConfirm', false)->set('momoSettled', 40000)
            ->call('openConfirm')->assertHasErrors('notes');

        // A typed amount is not overwritten
        $pay(1000);
        $wizard->dispatch('expense-added')->assertSet('momoSettled', 40000);
    }
}
