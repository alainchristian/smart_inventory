<?php

namespace Tests\Feature\DayClose;

use App\Livewire\Shop\DayClose\SessionActivityFeed;
use App\Models\DailySession;
use App\Models\User;
use App\Services\DayClose\DailySessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The Cash Register's "where is today's money" table. */
class MoneyByChannelTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $manager;
    private DailySession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $u = uniqid();
        $now = now();
        $this->shopId = DB::table('shops')->insertGetId([
            'name' => "Flow Test $u", 'code' => 'F' . substr($u, -8), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->manager = User::forceCreate([
            'name' => 'Flow Tester', 'email' => "flow$u@example.test", 'password' => 'x',
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId,
        ]);
        $this->session = DailySession::forceCreate([
            'shop_id' => $this->shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 10000, 'opened_by' => $this->manager->id, 'opened_at' => $now,
        ]);
    }

    private function sale(array $payments, $at = null): void
    {
        $total = array_sum($payments);
        $id = DB::table('sales')->insertGetId([
            'sale_number' => 'F-' . uniqid(), 'shop_id' => $this->shopId, 'sold_by' => $this->manager->id,
            'sale_date' => $at ?? now(), 'subtotal' => $total, 'total' => $total, 'payment_method' => array_key_first($payments),
            'type' => 'individual_items', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($payments as $method => $amount) {
            DB::table('sale_payments')->insert(['sale_id' => $id, 'payment_method' => $method, 'amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function refund(string $method, int $amount): void
    {
        DB::table('returns')->insert([
            'return_number' => 'R-' . uniqid(), 'shop_id' => $this->shopId, 'reason' => 'defective', 'refund_amount' => $amount,
            'refund_method' => $method, 'is_exchange' => false, 'processed_by' => $this->manager->id, 'processed_at' => now(), 'effects_applied_at' => now(), 'approved_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function deposit(string $source, int $amount): void
    {
        DB::table('bank_deposits')->insert([
            'daily_session_id' => $this->session->id, 'shop_id' => $this->shopId, 'amount' => $amount, 'source' => $source,
            'deposited_by' => $this->manager->id, 'deposited_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_net_is_split_by_where_the_money_is(): void
    {
        $this->sale(['cash' => 50000, 'mobile_money' => 20000, 'card' => 5000, 'credit' => 9000]);
        $this->refund('cash', 3000);
        $this->refund('mobile_money', 2000);
        $this->refund('credit_balance', 1000);   // no money handed over
        $this->deposit('cash', 30000);

        $flows = Livewire::actingAs($this->manager)
            ->test(SessionActivityFeed::class, ['dailySessionId' => $this->session->id])
            ->assertSee('Change today')->assertSee('Balance now')->assertSee('Moved to bank')->assertSee('taken off debt')
            ->viewData('flows');

        $this->assertSame(['cash' => 17000, 'momo' => 18000, 'bank' => 35000, 'other' => 0], $flows['net']);
        $this->assertSame(9000, $flows['credit']);
        // A deposit only moves money
        $this->assertSame(0, array_sum($flows['rows']['Moved to bank']));

        // The nets are the same figures as the cards above
        $s = app(DailySessionService::class)->computeLiveSummary($this->session);
        $this->assertSame($s['expected_cash'], $this->session->opening_balance + $flows['net']['cash']);
        $this->assertSame(18000, $s['momo_available']);
        $this->assertSame(35000, $s['bank_available']);
    }

    public function test_a_negative_change_still_shows_the_cash_that_is_in_the_drawer(): void
    {
        // Opened with 10,000; 5,000 of cash came in, then 8,000 went to the bank: change −3,000
        $this->sale(['cash' => 5000, 'mobile_money' => 4000]);
        $this->deposit('cash', 8000);

        $c = Livewire::actingAs($this->manager)
            ->test(SessionActivityFeed::class, ['dailySessionId' => $this->session->id])
            ->assertSee('Opening balance')->assertSee('Change today')->assertSee('Balance now')
            ->assertSee('put into the account today');

        $rows = $c->viewData('balances')['rows'];
        $this->assertSame(-3000, $c->viewData('flows')['net']['cash']);
        $this->assertSame(10000, $rows['Opening balance']['values']['cash']);
        // Same figure as "Expected in drawer"
        $expected = app(DailySessionService::class)->computeLiveSummary($this->session)['expected_cash'];
        $this->assertSame(7000, $expected);
        $this->assertSame($expected, $rows['Balance at the end']['values']['cash']);
        // MoMo / bank: what this shop's sales brought in today, starting from 0 each day
        $this->assertSame(0, $rows['Opening balance']['values']['momo']);
        $this->assertSame(4000, $rows['Balance at the end']['values']['momo']);
        $this->assertSame(8000, $rows['Balance at the end']['values']['bank']);   // the cash deposited today
        $this->assertSame(4000, $c->viewData('flows')['net']['momo']);
    }

    public function test_an_owner_recorded_balance_never_shows_on_a_shop_register(): void
    {
        \App\Models\ChannelBalanceEntry::create(['channel' => 'momo', 'kind' => 'count',
            'entry_date' => business_today()->subDay()->toDateString(), 'amount' => 90000, 'recorded_by' => $this->manager->id]);
        $this->sale(['mobile_money' => 4000]);

        Livewire::actingAs($this->manager)
            ->test(SessionActivityFeed::class, ['dailySessionId' => $this->session->id])
            ->assertDontSee('90,000')->assertDontSee('94,000');
    }

    public function test_activity_list_uses_the_business_day(): void
    {
        // 00:30 Kigali today is still yesterday in UTC
        $justAfterMidnight = business_today()->startOfDay()->addMinutes(30)->utc();
        $this->sale(['cash' => 7000], $justAfterMidnight);

        $flows = Livewire::actingAs($this->manager)
            ->test(SessionActivityFeed::class, ['dailySessionId' => $this->session->id])
            ->assertSee('7,000')
            ->viewData('flows');

        $this->assertSame(7000, $flows['net']['cash']);
    }
}
