<?php

namespace Tests\Feature\Reports;

use App\Models\ChannelBalanceEntry;
use App\Models\DailySession;
use App\Models\User;
use App\Services\DayClose\MoneyTrailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "Where the money is": every channel from opening to closing, owner-only facts included. */
class MoneyTrailTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $this->shopId = DB::table('shops')->insertGetId(['name' => "Trail $u", 'code' => 'T' . substr($u, -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->userId = User::forceCreate(['name' => 'Trail', 'email' => "tr$u@example.test", 'password' => 'x', 'role' => 'owner'])->id;
    }

    private function day(string $date, int $opening, array $sale, array $close = []): void
    {
        $session = DailySession::forceCreate([
            'shop_id' => $this->shopId, 'session_date' => $date, 'opening_balance' => $opening,
            'opened_by' => $this->userId, 'opened_at' => $date . ' 05:00:00',
            'status' => $close ? 'closed' : 'open',
        ] + ($close ? ['closed_by' => $this->userId, 'closed_at' => $date . ' 16:00:00'] + $close : []));

        $at = \Carbon\Carbon::parse("$date 10:00", config('tenant.timezone'))->utc();
        $total = array_sum($sale);
        $id = DB::table('sales')->insertGetId([
            'sale_number' => 'T-' . uniqid(), 'shop_id' => $this->shopId, 'sold_by' => $this->userId, 'sale_date' => $at,
            'subtotal' => $total, 'total' => $total, 'payment_method' => array_key_first($sale), 'type' => 'individual_items',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($sale as $method => $amount) {
            DB::table('sale_payments')->insert(['sale_id' => $id, 'payment_method' => $method, 'amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function entry(string $channel, string $kind, string $date, int $amount): void
    {
        ChannelBalanceEntry::create(['channel' => $channel, 'kind' => $kind, 'entry_date' => $date, 'amount' => $amount, 'recorded_by' => $this->userId]);
    }

    private function trail(string $from, string $to): array
    {
        // The whole-business table: the only place MoMo / bank carry a balance
        return app(MoneyTrailService::class)->build(null, $from, $to, true)['total'];
    }

    private function assertBalances(array $block): void
    {
        foreach ($block['channels'] as $name => $r) {
            $this->assertSame(
                $r['opening'] + $r['in'] - $r['out'] - $r['moved'] - $r['passed'] - $r['owner_direct'] + $r['adjust'] + $r['unexplained'],
                $r['closing'],
                "$name does not add up",
            );
        }
    }

    private function twoDays(): void
    {
        $this->entry('momo', 'count', '2020-03-31', 100000);
        $this->day('2020-04-01', 10000, ['cash' => 50000, 'mobile_money' => 20000, 'card' => 5000, 'credit' => 7000], [
            'expected_cash' => 60000, 'actual_cash_counted' => 60000, 'cash_variance' => 0, 'cash_retained' => 20000,
            'momo_settled' => 20000, 'card_settled' => 5000,
        ]);
        $this->day('2020-04-02', 20000, ['mobile_money' => 10000], [
            'expected_cash' => 20000, 'actual_cash_counted' => 20000, 'cash_variance' => 0, 'cash_retained' => 20000,
            'momo_settled' => 0,
        ]);
    }

    public function test_one_day_follows_each_channel_from_opening_to_closing(): void
    {
        $this->twoDays();
        $b = $this->trail('2020-04-01', '2020-04-01');

        $this->assertEquals(["opening" => 10000, "in" => 50000, "unexplained" => 0, "passed" => 40000, "closing" => 20000],
            array_intersect_key($b['channels']['cash'], array_flip(['opening', 'in', 'passed', 'closing', 'unexplained'])));
        // MoMo started from the owner's confirmed 100,000. What came in was settled to the owner
        // inside the same account, so the account simply holds it: 120,000
        $this->assertSame(100000, $b['channels']['momo']['opening']);
        $this->assertSame(20000, $b['channels']['momo']['in']);
        $this->assertSame(0, $b['channels']['momo']['passed']);
        $this->assertSame(120000, $b['channels']['momo']['closing']);
        $this->assertTrue($b['channels']['momo']['anchored']);
        $this->assertFalse($b['channels']['bank']['anchored']);
        $this->assertSame(7000, $b['credit']['given']);
        $this->assertBalances($b);
    }

    public function test_a_count_below_expected_shows_as_not_explained_until_the_owner_records_a_withdrawal(): void
    {
        $this->twoDays();
        $this->entry('momo', 'count', '2020-04-02', 125000); // expected 130,000

        $b = $this->trail('2020-04-01', '2020-04-02');
        $this->assertSame(-5000, $b['channels']['momo']['unexplained']);
        $this->assertSame(125000, $b['channels']['momo']['closing']);
        $this->assertBalances($b);

        // The owner remembers: they took 5,000 out themselves
        $this->entry('momo', 'owner_withdrawal', '2020-04-02', 5000);
        $b = $this->trail('2020-04-01', '2020-04-02');
        $this->assertSame(0, $b['channels']['momo']['unexplained']);
        $this->assertSame(5000, $b['channels']['momo']['owner_direct']);
        $this->assertSame(125000, $b['channels']['momo']['closing']);
        $this->assertBalances($b);
    }

    public function test_the_balance_carries_into_a_later_period(): void
    {
        $this->twoDays();
        $this->entry('momo', 'owner_withdrawal', '2020-04-02', 5000);

        // Day 2 on its own opens with day 1's closing, not with zero
        $b = $this->trail('2020-04-02', '2020-04-02');
        $this->assertSame(120000, $b['channels']['momo']['opening']);
        $this->assertSame(125000, $b['channels']['momo']['closing']);
        $this->assertSame(20000, $b['channels']['cash']['opening']);
        $this->assertBalances($b);
    }

    public function test_without_any_count_the_first_one_sets_the_starting_balance(): void
    {
        $this->day('2020-05-01', 0, ['mobile_money' => 20000], ['expected_cash' => 0, 'actual_cash_counted' => 0, 'cash_variance' => 0, 'cash_retained' => 0, 'momo_settled' => 0]);
        $b = $this->trail('2020-05-01', '2020-05-01');
        $this->assertFalse($b['channels']['momo']['anchored']);
        $this->assertSame(0, $b['channels']['momo']['opening']);
        $this->assertSame(20000, $b['channels']['momo']['closing']);

        $this->entry('momo', 'count', '2020-05-01', 50000);
        $b = $this->trail('2020-05-01', '2020-05-01');
        $this->assertSame(30000, $b['channels']['momo']['opening']);   // 50,000 − the 20,000 that came in
        $this->assertSame(0, $b['channels']['momo']['unexplained']);
        $this->assertSame(50000, $b['channels']['momo']['closing']);
        $this->assertBalances($b);
    }

    public function test_a_cash_shortage_is_not_explained_cash(): void
    {
        $this->day('2020-06-01', 1000, ['cash' => 9000], ['expected_cash' => 10000, 'actual_cash_counted' => 9500, 'cash_variance' => -500, 'cash_retained' => 9500]);
        $b = $this->trail('2020-06-01', '2020-06-01');
        $this->assertSame(-500, $b['channels']['cash']['unexplained']);
        $this->assertSame(9500, $b['channels']['cash']['closing']);
        $this->assertBalances($b);
    }

    public function test_a_shops_own_table_counts_its_own_momo_and_bank_money(): void
    {
        $this->twoDays();
        $svc = app(MoneyTrailService::class);

        // Shop manager view: no business table, MoMo / bank are movement only
        $built = $svc->build($this->shopId, '2020-04-01', '2020-04-01');
        $this->assertNull($built['total']);
        $b = $built['shops'][$this->shopId];
        $this->assertSame(20000, $b['channels']['momo']['in']);
        $this->assertSame(0, $b['channels']['momo']['passed']);   // settling is not a movement
        $rows = collect($svc->rows($b))->keyBy('label');
        // The shop counts its own MoMo sales: starts the day at 0 and every column adds up.
        // Settling them to the owner is only a confirmation inside the same account.
        $this->assertSame(0, $rows['Opening balance']['values']['momo']);
        $this->assertSame(20000, $rows['Balance at the end']['values']['momo']);
        $this->assertSame(10000, $rows['Opening balance']['values']['cash']);
        $this->assertSame(20000, $rows['Balance at the end']['values']['cash']);
        $this->assertSame(20000, $rows['Change in the period']['values']['momo']);
        $this->assertBalances($b);   // every column adds up
        $this->assertStringContainsString('Confirmed at close', $svc->notes($b)[0][1]);
        $this->assertSame(['momo' => 20000, 'bank' => 5000], $b['settled']);

        // Day 2: only 10,000 came in and none was handed over. A manager sees that day alone...
        $day2 = $svc->build($this->shopId, '2020-04-02', '2020-04-02')['shops'][$this->shopId]['channels']['momo'];
        $this->assertSame([0, 10000, 10000], [$day2['opening'], $day2['in'], $day2['closing']]);

        // Per location only: the owner looking at ONE location gets that location, no business table
        $owner = $svc->build($this->shopId, '2020-04-01', '2020-04-01', true);
        $this->assertNull($owner['total']);
        $this->assertArrayHasKey($this->shopId, $owner['shops']);
        // ...and all locations together end with the "All locations" section
        $all = $svc->build(null, '2020-04-01', '2020-04-01', true);
        $titles = array_column($svc->sections($all), 'title');
        $this->assertSame('All locations', end($titles));
        $this->assertSame(120000, $all['total']['channels']['momo']['closing']);
    }

    public function test_momo_is_one_account_shared_by_every_shop(): void
    {
        $this->twoDays();
        $other = DB::table('shops')->insertGetId(['name' => 'Second ' . uniqid(), 'code' => 'X' . substr(uniqid(), -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $saved = $this->shopId;
        $this->shopId = $other;
        $this->day('2020-04-01', 0, ['mobile_money' => 30000], ['expected_cash' => 0, 'actual_cash_counted' => 0, 'cash_variance' => 0, 'cash_retained' => 0, 'momo_settled' => 10000]);
        $this->shopId = $saved;

        $momo = $this->trail('2020-04-01', '2020-04-01')['channels']['momo'];
        $this->assertSame(100000, $momo['opening']);          // the owner's single count
        $this->assertSame(50000, $momo['in']);                // 20,000 + 30,000 from both shops
        $this->assertSame(0, $momo['passed']);                // settled inside the same account
        $this->assertSame(150000, $momo['closing']);
        $this->assertBalances($this->trail('2020-04-01', '2020-04-01'));
    }

    public function test_the_owner_sees_what_each_shop_still_holds_and_it_adds_up_to_the_account(): void
    {
        $this->twoDays();   // count 100,000 on 31 Mar; shop hands over all of day 1, none of day 2
        $other = DB::table('shops')->insertGetId(['name' => 'Third ' . uniqid(), 'code' => 'Y' . substr(uniqid(), -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $saved = $this->shopId;
        $this->shopId = $other;
        $this->day('2020-04-01', 0, ['mobile_money' => 30000], ['expected_cash' => 0, 'actual_cash_counted' => 0, 'cash_variance' => 0, 'cash_retained' => 0, 'momo_settled' => 10000]);
        $this->shopId = $saved;

        $built = app(MoneyTrailService::class)->build(null, '2020-04-02', '2020-04-02', true);
        $mine  = $built['shops'][$this->shopId]['channels']['momo'];

        // Carried from day 1 (20,000 it put in the account), plus day 2's 10,000
        $this->assertSame([20000, 30000], [$mine['opening'], $mine['closing']]);
        $all = app(MoneyTrailService::class)->build(null, '2020-04-01', '2020-04-02', true);
        $held = $all['shops'][$this->shopId]['channels']['momo']['closing'] + $all['shops'][$other]['channels']['momo']['closing'];
        $this->assertSame(60000, $held);   // A 30,000 + B 30,000
        // The shops' balances add up to the account: last confirmed 100,000 + what the shops put in
        $this->assertSame(100000 + $held, $all['total']['channels']['momo']['closing']);
    }

    public function test_cash_sent_to_the_owner_by_momo_credits_the_momo_account(): void
    {
        $this->entry('momo', 'count', '2020-08-31', 50000);
        $this->day('2020-09-01', 0, ['cash' => 100000], [
            'expected_cash' => 100000, 'actual_cash_counted' => 100000, 'cash_variance' => 0,
            'cash_to_owner_momo' => 40000, 'cash_retained' => 60000,
        ]);

        $b = $this->trail('2020-09-01', '2020-09-01');
        $this->assertSame(40000, $b['channels']['cash']['passed']);
        $this->assertSame(60000, $b['channels']['cash']['closing']);
        $this->assertSame(90000, $b['channels']['momo']['closing']);   // 50,000 + the 40,000 received
        $this->assertBalances($b);

        // Nothing is lost across channels: cash −40,000 and MoMo +40,000
        $row = collect(app(MoneyTrailService::class)->rows($b))->firstWhere('label', 'Cash sent to the owner via MoMo');
        $this->assertSame([-40000, 40000, 0], [$row['values']['cash'], $row['values']['momo'], $row['values']['total']]);
    }

    public function test_cash_verification_flags_a_reconciliation_that_does_not_agree(): void
    {
        $this->day('2020-10-01', 1000, ['cash' => 9000], ['expected_cash' => 10000, 'total_sales_cash' => 9000, 'actual_cash_counted' => 10000, 'cash_variance' => 0, 'cash_retained' => 10000]);
        $svc = app(MoneyTrailService::class);
        $trail = $svc->build($this->shopId, '2020-10-01', '2020-10-01', true);
        $recon = app(\App\Services\DayClose\DailySessionService::class)->getCashReconciliation($this->shopId, '2020-10-01', '2020-10-01');

        // Everything agrees
        $this->assertSame([['shop_name' => $recon->first()->shop_name, 'ok' => true, 'issues' => []]], $svc->verifyCash($recon, $trail));

        // The lines no longer add up to the expected cash (stored total changed behind the lines)
        $recon->first()->other_adjustments = 700;
        $bad = $svc->verifyCash($recon, $trail)[0];
        $this->assertFalse($bad['ok']);
        $this->assertStringContainsString('700', $bad['issues'][0]);

        // The money table and the reconciliation disagree about cash in
        $recon->first()->other_adjustments = 0;
        $recon->first()->cash_sales += 500;
        $bad = $svc->verifyCash($recon, $trail)[0];
        $this->assertFalse($bad['ok']);
        $this->assertStringContainsString('cash in', $bad['issues'][0]);
    }

    public function test_accounts_table_reads_left_to_right_and_adds_up(): void
    {
        $ch = fn (array $o) => $o + ['opening' => 0, 'in' => 0, 'out' => 0, 'moved' => 0, 'passed' => 0, 'owner_direct' => 0, 'adjust' => 0, 'unexplained' => 0, 'closing' => 0, 'tracked' => true];
        $block = ['channels' => [
            'cash' => $ch(['opening' => 8363600, 'in' => 2407000, 'out' => 1510000, 'moved' => 6000000, 'passed' => 1000000, 'closing' => 2260600]),
            'momo' => $ch(['in' => 2300000, 'out' => 60000, 'passed' => -1000000, 'closing' => 3240000]),
            'bank' => $ch(['in' => 1400000, 'moved' => -6000000, 'closing' => 7400000]),
        ]];
        $svc = app(MoneyTrailService::class);
        $acc = $svc->accounts($block);

        $this->assertSame(['Cash', 'MoMo', 'Bank / card', 'Total'], array_column($acc['rows'], 'label'));
        foreach ($acc['rows'] as $r) {   // started + in − out + moved = balance on every row
            $c = $r['cells'];
            $this->assertSame($c['balance'], $c['started'] + $c['in'] - $c['out'] + $c['moved'] + $c['adjust'] + $c['unexplained']);
        }
        $t = $acc['rows'][3]['cells'];
        $this->assertSame([8363600, 6107000, 1570000, 0, 12900600], [$t['started'], $t['in'], $t['out'], $t['moved'], $t['balance']]);
        $this->assertSame(-7000000, $acc['rows'][0]['cells']['moved']);
        $this->assertSame(['cash → bank 6,000,000', "cash → the owner's MoMo 1,000,000"], $acc['moves']);
        $this->assertSame(['started', 'in', 'out', 'moved', 'balance'], array_keys($svc->accountColumns([$block])));
        $this->assertSame('—', $svc->accountCell('out', 0));
        $this->assertSame('0', $svc->accountCell('started', 0));
    }
}
