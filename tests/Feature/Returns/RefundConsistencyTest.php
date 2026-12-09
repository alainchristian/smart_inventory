<?php

namespace Tests\Feature\Returns;

use App\Livewire\Shop\Returns\ReturnList;
use App\Models\DailySession;
use App\Models\User;
use App\Services\Analytics\LossAnalyticsService;
use App\Services\DayClose\DailySessionService;
use App\Services\Returns\RefundFigures;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** One day with every kind of return: every module must read the same refund figures. */
class RefundConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $manager;
    private DailySession $session;

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $this->shopId = DB::table('shops')->insertGetId([
            'name' => "Cons $u", 'code' => 'C' . substr($u, -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->manager = User::forceCreate([
            'name' => 'Cons', 'email' => "cons$u@example.test", 'password' => 'x',
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId,
        ]);
        $this->session = DailySession::forceCreate([
            'shop_id' => $this->shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->manager->id, 'opened_at' => now(),
        ]);

        $this->ret('cash', 9900);
        $this->ret('mobile_money', 66667);
        $this->ret('credit_balance', 1000);
        $this->ret('cash', 0, exchange: true);                         // exchange
        $this->ret('cash', 0, applied: false, requested: 5000);        // held
        $this->ret('cash', 7000, deleted: true);                       // rejected
    }

    private function ret(string $method, int $amount, bool $exchange = false, bool $applied = true, int $requested = 0, bool $deleted = false): void
    {
        DB::table('returns')->insert([
            'return_number' => 'R-' . uniqid(), 'shop_id' => $this->shopId, 'reason' => 'defective',
            'refund_amount' => $amount, 'requested_refund' => $requested ?: $amount, 'refund_method' => $method,
            'is_exchange' => $exchange, 'processed_by' => $this->manager->id, 'processed_at' => now(),
            'effects_applied_at' => $applied ? now() : null, 'approved_at' => $applied ? now() : null,
            'deleted_at' => $deleted ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_every_module_reads_the_same_refunds(): void
    {
        $day = business_today()->toDateString();
        [$from, $to] = app(DailySessionService::class)->businessDayRangeUtc($day);

        $all = app(RefundFigures::class)->total($this->shopId, $from, $to);
        $this->assertSame(77567, $all);

        $live = app(DailySessionService::class)->computeLiveSummary($this->session);
        $this->assertSame(9900, $live['total_refunds_cash']);
        $this->assertSame(66667, $live['total_refunds_momo']);
        $this->assertSame(1000, $live['total_refunds_credit']);
        $this->assertSame($all, $live['total_refunds']);

        $range = app(DailySessionService::class)->computeRangeSummary($this->shopId, $day, $day);
        $this->assertSame($all, $range['total_refunds']);

        $loss = app(LossAnalyticsService::class)->getLossKpis($day, $day, "shop:{$this->shopId}");
        $this->assertSame($all, (int) $loss['total_refunds']);

        $this->actingAs($this->manager);
        $kpi = Livewire::test(ReturnList::class)->viewData('kpiStats');
        $this->assertSame($all, $kpi['total_refunds']);
        $this->assertSame(3, $kpi['refund_count']);
        $this->assertSame(9900, $kpi['refunds_cash']);
    }
}
