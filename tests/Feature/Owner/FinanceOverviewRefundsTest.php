<?php

namespace Tests\Feature\Owner;

use App\Livewire\Owner\Finance\FinanceOverview;
use App\Models\DailySession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Finance Overview reads refunds through the shared rule, including days with no session. */
class FinanceOverviewRefundsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_refunds_come_from_the_shared_rule_and_cover_days_without_a_session(): void
    {
        $u = uniqid();
        $shop = DB::table('shops')->insertGetId(['name' => "Fin $u", 'code' => 'N' . substr($u, -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::forceCreate(['name' => 'Own', 'email' => "own$u@example.test", 'password' => 'x', 'role' => 'owner']);
        $mgr = User::forceCreate(['name' => 'M', 'email' => "m$u@example.test", 'password' => 'x', 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $shop]);

        $day1 = business_today()->subDays(2);
        $day2 = business_today()->subDay();   // no session this day
        DailySession::forceCreate([
            'shop_id' => $shop, 'session_date' => $day1->toDateString(), 'status' => 'closed',
            'opening_balance' => 0, 'opened_by' => $mgr->id, 'opened_at' => $day1->copy()->setTime(8, 0)->utc(),
        ]);

        $ret = fn ($day, int $amount, string $method, bool $applied = true) => DB::table('returns')->insert([
            'return_number' => 'R-' . uniqid(), 'shop_id' => $shop, 'reason' => 'defective', 'refund_amount' => $amount,
            'requested_refund' => $amount, 'refund_method' => $method, 'is_exchange' => false, 'processed_by' => $mgr->id,
            'processed_at' => $day->copy()->setTime(10, 0)->utc(), 'effects_applied_at' => $applied ? now() : null,
            'approved_at' => $applied ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ret($day1, 9900, 'cash');
        $ret($day1, 66667, 'mobile_money');
        $ret($day1, 5000, 'cash', applied: false);   // held: never counted
        $ret($day2, 4000, 'cash');                   // day without a session

        $this->actingAs($owner);
        $c = Livewire::test(FinanceOverview::class)
            ->set('shopFilter', (string) $shop)->set('dateFrom', $day1->toDateString())->set('dateTo', $day2->toDateString())
            ->call('loadData');

        $rows = collect($c->get('rows'))->keyBy('session_date');
        $this->assertSame(76567, (int) $rows[$day1->toDateString()]['refunds']);
        $this->assertSame(4000, (int) $rows[$day2->toDateString()]['refunds']);
        $this->assertSame(80567, array_sum($c->get('chartData')['refunds']));
    }
}
