<?php

namespace Tests\Feature\Returns;

use App\Livewire\Shop\Sales\SalesIndex;
use App\Models\DailySession;
use App\Models\Product;
use App\Models\ReturnModel;
use App\Models\Sale;
use App\Models\User;
use App\Services\Analytics\FinanceAnalyticsService;
use App\Services\Analytics\SalesAnalyticsService;
use App\Services\DayClose\DailySessionService;
use App\Services\Returns\RefundFigures;
use App\Services\Returns\ReturnService;
use App\Services\Sales\SaleService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A refund is a transaction of the day it is approved: every module that counts
 * money shows the same net sales and the same profit, and a held return counts nowhere.
 *
 * One dozen plates sold for 5,000 (cost 12 × 300 = 3,600). Half comes back in good
 * shape, refunded in cash: 2,500 off sales, 6 × 300 = 1,800 of cost back in stock.
 * Net sales 2,500; gross profit 2,500 − (3,600 − 1,800) = 700.
 * Runs on smart_inventory_test only (phpunit.xml + TestCase guard).
 */
class RefundEverywhereTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $seller;
    private User $owner;
    private Product $plates;
    private Sale $sale;
    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $u   = uniqid();
        $now = now()->toDateTimeString();
        $this->today = business_today()->toDateString();

        $wh = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->shopId = DB::table('shops')->insertGetId([
            'name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true,
            'default_warehouse_id' => $wh, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->seller = User::forceCreate([
            'name' => 'Seller', 'email' => "fs$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId,
        ]);
        $this->owner = User::forceCreate([
            'name' => 'Owner', 'email' => "fo$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'owner',
        ]);
        DailySession::forceCreate([
            'shop_id' => $this->shopId, 'session_date' => $this->today, 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->seller->id, 'opened_at' => now(),
        ]);

        $cat = DB::table('categories')->insertGetId(['name' => "Kitchen $u", 'code' => 'KI' . substr($u, -7), 'created_at' => $now, 'updated_at' => $now]);
        $s = app(SettingsService::class);
        $s->set('allow_individual_item_sales', true);
        $s->set('individual_sale_category_ids', [$cat]);
        $s->set('allow_seller_returns', true);
        $s->set('return_approval_threshold', 100000);
        $s->set('max_return_days', 30);

        $this->plates = Product::forceCreate([
            'sku' => 'PL' . $u, 'name' => "Plate $u", 'items_per_box' => 24, 'category_id' => $cat,
            'purchase_price' => 300, 'selling_price' => 500, 'box_selling_price' => 11000, 'is_active' => true,
            'low_stock_threshold' => 10, 'reorder_point' => 20,
        ]);
        $this->plates->sellUnits()->create(['name' => 'Dozen', 'size' => 12, 'price' => 5000]);
        DB::table('boxes')->insert([
            'product_id' => $this->plates->id, 'box_code' => 'B' . uniqid(), 'items_total' => 24, 'items_remaining' => 24,
            'status' => 'full', 'location_type' => 'shop', 'location_id' => $this->shopId,
            'received_by' => $this->seller->id, 'received_at' => '2026-01-01', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->actingAs($this->seller);
        $this->sale = (new SaleService())->createMixedSale([
            'shop_id'  => $this->shopId,
            'payments' => [['method' => 'cash', 'amount' => 5000, 'reference' => null]],
            'items'    => [[
                'product_id' => $this->plates->id, 'source' => 'shop', 'source_id' => $this->shopId,
                'mode' => 'item', 'items_per_box' => 24, 'price_modified' => false, 'qty' => 1, 'unit_size' => 12, 'price' => 5000,
            ]],
        ]);

        // Approved: 6 good pieces back, cash refund
        $this->refund(6, 'cash');
        // Held: refunding by MoMo a sale paid in cash needs the owner
        $held = $this->refund(2, 'mobile_money');
        $this->assertTrue($held->requires_approval || $held->effects_applied_at === null, 'second return should be held');
    }

    private function refund(int $pieces, string $method): ReturnModel
    {
        return app(ReturnService::class)->processReturn([
            'shop_id' => $this->shopId, 'sale_id' => $this->sale->id, 'reason' => 'customer_request', 'refund_method' => $method,
            'items'   => [['original_sale_item_id' => $this->sale->items()->first()->id, 'mode' => 'item', 'qty' => $pieces, 'qty_damaged' => 0]],
        ], $this->seller);
    }

    public function test_shared_figures_count_the_approved_refund_only(): void
    {
        [$from, $to] = app(DailySessionService::class)->businessDayRangeUtc($this->today);
        $f = app(RefundFigures::class);

        $this->assertSame(['amount' => 2500, 'count' => 1], $f->summary($this->shopId, $from, $to));
        $this->assertSame(1800, $f->costBack($this->shopId, $from, $to));
        $this->assertSame(2500, $f->byMethod($this->shopId, $from, $to)['cash']);
        $this->assertSame(0, $f->byMethod($this->shopId, $from, $to)['mobile_money']);
        $this->assertSame(2500, $f->forSales([$this->sale->id])[$this->sale->id]['amount']);
    }

    public function test_daily_report_shows_net_sales_and_profit_after_the_refund(): void
    {
        $s = app(DailySessionService::class)->computeRangeSummary($this->shopId, $this->today, $this->today);

        $this->assertSame(5000, $s['total_sales']);
        $this->assertSame(2500, $s['total_refunds']);
        $this->assertSame(2500, $s['total_refunds_money']);
        $this->assertSame(2500, $s['net_sales']);
        $this->assertSame(1800, $s['refunds_cost_back']);
        $this->assertSame(1800, $s['total_cogs']);
        $this->assertSame(700, $s['gross_profit']);
    }

    public function test_sales_and_finance_analytics_agree(): void
    {
        $loc   = 'shop:' . $this->shopId;
        $sales = app(SalesAnalyticsService::class);

        $kpis = $sales->getRevenueKpis($this->today, $this->today, $loc);
        $this->assertSame(5000, (int) $kpis['total_revenue']);
        $this->assertSame(2500, $kpis['refunds']);
        $this->assertSame(2500, $kpis['net_revenue']);

        $gp = $sales->getGrossProfitKpis($this->today, $this->today, $loc);
        $this->assertSame(2500, $gp['net_revenue']);
        $this->assertSame(700, $gp['gross_profit']);

        $impact = $sales->getReturnsImpact($this->today, $this->today, $loc);
        $this->assertSame(2500, $impact['returned_revenue']);

        $day = collect($sales->getDailyScorecard($this->today, $this->today, $loc))->firstWhere('date', $this->today);
        $this->assertSame(2500, $day['net_revenue']);
        $this->assertSame(700, $day['gross_profit']);

        $tx = collect($sales->getRecentTransactions($this->today, $this->today, $loc));
        $this->assertSame(-2500, $tx->firstWhere('kind', 'refund')['total']);

        $cash = collect($sales->getPaymentMethodBreakdown($this->today, $this->today, $loc))->firstWhere('method', 'cash');
        $this->assertSame(2500, $cash['net_revenue']);

        $fin = app(FinanceAnalyticsService::class);
        $net = $fin->getNetOperatingResult($this->today, $this->today, $loc);
        $this->assertSame(2500, $net['revenue']);
        $this->assertSame(700, $net['gross_profit']);

        $is = $fin->getIncomeStatement($this->today, $this->today, $loc);
        $this->assertSame(2500, $is['total_returns']);
        $this->assertSame(2500, $is['net_revenue']);
    }

    public function test_sales_history_marks_the_sale_and_nets_the_total(): void
    {
        Livewire::actingAs($this->seller)->test(SalesIndex::class)
            ->assertSee('Partly returned')
            ->assertSee('Net Revenue')
            ->assertViewHas('summaryRefunds', 2500);
    }

    public function test_owner_sale_page_lists_the_refund(): void
    {
        $this->actingAs($this->owner)->get(route('owner.sales.show', $this->sale->id))
            ->assertOk()
            ->assertSee('Partly returned')
            ->assertSee('2,500 RWF refunded');
    }
}
