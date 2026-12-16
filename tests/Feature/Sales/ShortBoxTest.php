<?php

namespace Tests\Feature\Sales;

use App\Livewire\Inventory\LooseBoxes;
use App\Models\Box;
use App\Models\DailySession;
use App\Models\Product;
use App\Models\User;
use App\Services\Returns\ReturnService;
use App\Services\Sales\SaleService;
use App\Services\Sales\ShortBoxService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Short boxes: owner prices an opened box, a shop sells it as one final sale. */
class ShortBoxTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $seller;
    private User $owner;
    private Product $plates;   // 24 per box, 500 a piece, 11,000 a box, cost 300

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $now = now()->toDateTimeString();
        $wh = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->shopId = DB::table('shops')->insertGetId([
            'name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'default_warehouse_id' => $wh, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->seller = User::forceCreate(['name' => 'Seller', 'email' => "sb$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId]);
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => "sbo$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false, 'role' => 'owner']);
        DailySession::forceCreate(['shop_id' => $this->shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->seller->id, 'opened_at' => now()]);
        $cat = DB::table('categories')->insertGetId(['name' => "K $u", 'code' => 'K' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $s = app(SettingsService::class);
        $s->set('allow_individual_item_sales', true);
        $s->set('individual_sale_category_ids', [$cat]);
        $this->plates = Product::forceCreate(['sku' => 'PL' . $u, 'name' => "Plate $u", 'items_per_box' => 24, 'category_id' => $cat,
            'purchase_price' => 300, 'selling_price' => 500, 'box_selling_price' => 11000, 'is_active' => true, 'low_stock_threshold' => 10, 'reorder_point' => 20]);
    }

    private function box(int $remaining): Box
    {
        $id = DB::table('boxes')->insertGetId([
            'product_id' => $this->plates->id, 'box_code' => 'B' . uniqid(), 'items_total' => 24, 'items_remaining' => $remaining,
            'status' => $remaining >= 24 ? 'full' : 'partial', 'location_type' => 'shop', 'location_id' => $this->shopId,
            'received_by' => $this->seller->id, 'received_at' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return Box::find($id);
    }

    private function sellShort(Box $box, int $price): \App\Models\Sale
    {
        $this->actingAs($this->seller);
        return (new SaleService())->createMixedSale([
            'shop_id'  => $this->shopId,
            'payments' => [['method' => 'cash', 'amount' => $price, 'reference' => null]],
            'items'    => [['product_id' => $this->plates->id, 'source' => 'shop', 'source_id' => $this->shopId, 'mode' => 'short_box',
                'box_id' => $box->id, 'qty' => 1, 'price' => 1, 'items_per_box' => 24, 'price_modified' => false]],
        ]);
    }

    public function test_suggested_price_is_proportional_and_only_the_owner_can_offer(): void
    {
        $box = $this->box(18);
        $svc = app(ShortBoxService::class);
        $this->assertTrue($svc->isShort($box));
        $this->assertSame(8250, $svc->suggestedPrice($box));   // 11,000 × 18 / 24

        try {
            $svc->offer($box, 8000, $this->seller);
            $this->fail('shop manager must not set prices');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('owner', $e->getMessage());
        }
        $svc->offer($box, 8000, $this->owner);
        $this->assertTrue($svc->isOffered($box->fresh()));
    }

    public function test_sold_at_the_owners_price_not_the_browsers_and_is_logged(): void
    {
        $box = $this->box(18);
        app(ShortBoxService::class)->offer($box, 8000, $this->owner);

        $sale = $this->sellShort($box, 8000);

        $line = $sale->items()->firstOrFail();
        $this->assertSame(8000, (int) $sale->total);
        $this->assertSame(8000, (int) $line->line_total);
        $this->assertSame('short_box', $line->special_kind);
        $this->assertSame(18, (int) $line->quantity_sold);
        $this->assertFalse((bool) $sale->has_price_override);
        $this->assertSame(0, (int) $box->fresh()->items_remaining);
        $this->assertNull($box->fresh()->short_sale_price);
    }

    public function test_an_offer_goes_stale_when_the_box_changes(): void
    {
        $box = $this->box(18);
        app(ShortBoxService::class)->offer($box, 8000, $this->owner);
        DB::table('boxes')->where('id', $box->id)->update(['items_remaining' => 15]);

        $this->assertFalse(app(ShortBoxService::class)->isOffered($box->fresh()));
        $this->expectException(\DomainException::class);
        $this->sellShort($box, 8000);
    }

    public function test_an_unpriced_box_cannot_be_sold_as_a_short_box(): void
    {
        $box = $this->box(18);
        $this->expectException(\DomainException::class);
        $this->sellShort($box, 5000);
    }

    public function test_a_special_sale_cannot_be_returned(): void
    {
        $box = $this->box(18);
        app(ShortBoxService::class)->offer($box, 8000, $this->owner);
        $sale = $this->sellShort($box, 8000);
        $item = $sale->items()->first();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('final');
        app(ReturnService::class)->processReturn([
            'shop_id' => $this->shopId, 'sale_id' => $sale->id, 'reason' => 'customer_request', 'refund_method' => 'cash',
            'items' => [['original_sale_item_id' => $item->id, 'mode' => 'item', 'qty' => 18, 'qty_damaged' => 0]],
        ], $this->seller);
    }

    public function test_owner_page_sets_prices_and_shop_managers_cannot_offer_whole(): void
    {
        $box = $this->box(18);

        Livewire::actingAs($this->owner)->test(LooseBoxes::class)
            ->call('openPrice', $box->id)->assertSet('price', '8250')
            ->set('price', '9000')->call('savePrice')->assertSet('pricingId', null);
        $this->assertSame(9000, (int) $box->fresh()->short_sale_price);

        Livewire::actingAs($this->owner)->test(LooseBoxes::class)->call('withdraw', $box->id);
        $this->assertNull($box->fresh()->short_sale_price);

        // Shop managers see the page (piece prices) but can't offer a box whole
        Livewire::actingAs($this->seller)->test(LooseBoxes::class)->assertOk()
            ->call('openPrice', $box->id)->assertSet('pricingId', null);
    }

    public function test_price_may_not_exceed_a_full_box(): void
    {
        $box = $this->box(18);
        $this->expectException(\DomainException::class);
        app(ShortBoxService::class)->offer($box, 12000, $this->owner);
    }

    private function damaged(int $qty = 10): \App\Models\DamagedGood
    {
        return \App\Models\DamagedGood::create([
            'damage_reference' => 'T' . substr(uniqid(), -8), 'source_type' => 'manual', 'product_id' => $this->plates->id,
            'quantity_damaged' => $qty, 'location_type' => 'shop', 'location_id' => $this->shopId,
            'disposition' => 'pending', 'damage_description' => 'Cracked', 'estimated_loss' => 5000, 'recorded_by' => $this->seller->id, 'recorded_at' => now(),
        ]);
    }

    private function sellClear(int $id, int $qty, int $pay): \App\Models\Sale
    {
        $this->actingAs($this->seller);
        return (new SaleService())->createMixedSale([
            'shop_id' => $this->shopId,
            'payments' => [['method' => 'cash', 'amount' => $pay, 'reference' => null]],
            'items' => [['product_id' => $this->plates->id, 'source' => 'shop', 'source_id' => $this->shopId, 'mode' => 'clearance',
                'damaged_good_id' => $id, 'qty' => $qty, 'price' => 1, 'items_per_box' => 24, 'price_modified' => false]],
        ]);
    }

    public function test_clearance_is_priced_per_piece_and_sold_down(): void
    {
        $dg = $this->damaged(10);
        $svc = app(\App\Services\Sales\ClearanceService::class);
        $elsewhere = $this->seller->replicate()->forceFill(['location_id' => $this->shopId + 100000]);
        try { $svc->offer($dg, 200, 10, $elsewhere); $this->fail('another shop'); } catch (\DomainException $e) { $this->assertStringContainsString('owner', $e->getMessage()); }
        try { $svc->offer($dg, 600, 10, $this->owner); $this->fail('above normal'); } catch (\DomainException $e) { $this->assertStringContainsString('higher', $e->getMessage()); }
        $svc->offer($dg, 200, 8, $this->owner);

        $sale = $this->sellClear($dg->id, 3, 600);
        $line = $sale->items()->first();
        $this->assertSame(600, (int) $sale->total);
        $this->assertSame('damaged_clearance', $line->special_kind);
        $this->assertSame(5, (int) $dg->fresh()->clearance_qty_left);

        $this->expectException(\DomainException::class);
        $this->sellClear($dg->id, 6, 1200);   // only 5 left
    }

    public function test_clearance_lines_cannot_be_returned_and_cost_nothing_in_profit(): void
    {
        $dg = $this->damaged(4);
        app(\App\Services\Sales\ClearanceService::class)->offer($dg, 200, 4, $this->owner);
        $sale = $this->sellClear($dg->id, 2, 400);
        $item = $sale->items()->first();
        $this->assertTrue($item->isSpecialSale());

        $row = DB::selectOne("SELECT SUM(sale_items.line_total - (CASE WHEN sale_items.damaged_good_id IS NOT NULL THEN 0 ELSE products.purchase_price END * sale_items.quantity_sold)) p FROM sale_items JOIN products ON products.id = sale_items.product_id WHERE sale_items.id = ?", [$item->id]);
        $this->assertSame(400, (int) $row->p);

        $this->expectException(\DomainException::class);
        app(ReturnService::class)->processReturn([
            'shop_id' => $this->shopId, 'sale_id' => $sale->id, 'reason' => 'customer_request', 'refund_method' => 'cash',
            'items' => [['original_sale_item_id' => $item->id, 'mode' => 'item', 'qty' => 2, 'qty_damaged' => 0]],
        ], $this->seller);
    }

    public function test_special_sales_show_in_daily_report_loss_recovery_and_sale_labels(): void
    {
        $box = $this->box(18);
        app(ShortBoxService::class)->offer($box, 8000, $this->owner);
        $sale1 = $this->sellShort($box, 8000);
        $dg = $this->damaged(4);
        app(\App\Services\Sales\ClearanceService::class)->offer($dg, 200, 4, $this->owner);
        $sale2 = $this->sellClear($dg->id, 3, 600);

        $this->assertSame('Short box', $sale1->items()->first()->specialLabel());
        $this->assertSame('Damaged clearance', $sale2->fresh()->groupedItems()->first()['special_label']);

        $d = business_today();
        $sum = app(\App\Services\DayClose\DailySessionService::class)->computeRangeSummary($this->shopId, $d->toDateString(), $d->toDateString());
        $this->assertSame(8600, $sum['special_sales_total']);
        $this->assertCount(2, $sum['special_sales']);

        $k = app(\App\Services\Analytics\LossAnalyticsService::class)->getLossKpis($d->toDateString(), $d->toDateString(), 'shop:' . $this->shopId);
        $this->assertSame(600, $k['recovered']);
    }

    public function test_clearance_sells_through_a_modal_like_loose_boxes(): void
    {
        $dg = $this->damaged(6);
        app(\App\Services\Sales\ClearanceService::class)->offer($dg, 200, 6, $this->owner);

        $pos = Livewire::actingAs($this->seller)->test(\App\Livewire\Shop\Sales\UnifiedPos::class)
            ->assertSee('Show clearance')
            ->call('openClearance', $dg->id)->assertSet('clearanceId', $dg->id)->assertSet('clearanceQty', 1)
            ->set('clearanceQty', 9)->call('confirmClearance')->assertHasErrors('clearanceQty')
            ->set('clearanceQty', 4)->call('confirmClearance')->assertSet('clearanceId', null);
        $line = $pos->get('cart')[0];
        $this->assertSame(4, $line['qty']);
        $this->assertSame(800, $line['line_total']);

        // The pencil reopens the modal; the quantity is replaced, not added
        $pos->call('openEditItem', 0)->assertSet('clearanceId', $dg->id)->assertSet('clearanceQty', 4)
            ->set('clearanceQty', 2)->call('confirmClearance');
        $this->assertSame(2, $pos->get('cart')[0]['qty']);

        $pos->call('openClearance', $dg->id)->call('removeClearance');
        $this->assertCount(0, $pos->get('cart'));
    }

    public function test_clearance_of_one_product_at_one_price_is_one_line_and_draws_from_every_record(): void
    {
        $svc = app(\App\Services\Sales\ClearanceService::class);
        [$a, $b, $c] = [$this->damaged(3), $this->damaged(4), $this->damaged(2)];
        $svc->offer($a, 200, 3, $this->owner);
        $svc->offer($b, 200, 4, $this->owner);
        $svc->offer($c, 150, 2, $this->owner);   // another price stays its own line

        $pos = Livewire::actingAs($this->seller)->test(\App\Livewire\Shop\Sales\UnifiedPos::class);
        $rows = collect($pos->get('clearance'))->keyBy('price');
        $this->assertCount(2, $rows);
        $this->assertSame(7, $rows[200]['left']);
        $this->assertSame(2, $rows[150]['left']);

        // Any of the grouped records opens the one line
        $pos->call('openClearance', $b->id)->assertSet('clearanceId', $a->id)
            ->set('clearanceQty', 5)->call('confirmClearance')->assertHasNoErrors();
        $this->assertCount(1, $pos->get('cart'));

        $sale = $this->sellClear($a->id, 5, 1000);
        $this->assertSame(1000, (int) $sale->total);
        $this->assertSame(0, (int) $a->fresh()->clearance_qty_left);
        $this->assertSame(2, (int) $b->fresh()->clearance_qty_left);
        $this->assertSame(2, (int) $c->fresh()->clearance_qty_left);

        // The first record is used up: a line still pointing at it sells from the rest
        $this->sellClear($a->id, 2, 400);
        $this->assertSame(0, (int) $b->fresh()->clearance_qty_left);
    }
}
