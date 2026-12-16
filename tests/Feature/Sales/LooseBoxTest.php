<?php

namespace Tests\Feature\Sales;

use App\Livewire\Inventory\LooseBoxes;
use App\Livewire\Shop\Sales\UnifiedPos;
use App\Models\Alert;
use App\Models\Box;
use App\Models\DailySession;
use App\Models\Product;
use App\Models\User;
use App\Services\Sales\LooseBoxService;
use App\Services\Sales\SaleService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Loose boxes: opened boxes of box-only products are sold by the piece. */
class LooseBoxTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private int $otherShopId;
    private int $warehouseId;
    private User $seller;
    private User $owner;
    private Product $shoes;   // box-only category, 12 per box, box 60,000 → 5,000 a piece, cost 3,000

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $now = now()->toDateTimeString();
        $wh = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->warehouseId = $wh;
        $this->shopId = DB::table('shops')->insertGetId([
            'name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'default_warehouse_id' => $wh, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->otherShopId = DB::table('shops')->insertGetId([
            'name' => "Other $u", 'code' => 'O' . substr($u, -8), 'is_active' => true, 'default_warehouse_id' => $wh, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->seller = User::forceCreate(['name' => 'Seller', 'email' => "lb$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId]);
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => "lbo$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false, 'role' => 'owner']);
        DailySession::forceCreate(['shop_id' => $this->shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->seller->id, 'opened_at' => now()]);

        $boxOnly = DB::table('categories')->insertGetId(['name' => "Shoes $u", 'code' => 'K' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $other   = DB::table('categories')->insertGetId(['name' => "Cups $u", 'code' => 'C' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $s = app(SettingsService::class);
        $s->set('allow_individual_item_sales', true);
        $s->set('individual_sale_category_ids', [$other]);   // shoes: full box only

        $this->shoes = Product::forceCreate(['sku' => 'SH' . $u, 'name' => "Shoe $u", 'items_per_box' => 12, 'category_id' => $boxOnly,
            'purchase_price' => 3000, 'selling_price' => 5000, 'box_selling_price' => 60000, 'is_active' => true, 'low_stock_threshold' => 1, 'reorder_point' => 2]);
    }

    private function box(int $remaining, ?int $shopId = null, string $where = 'shop'): Box
    {
        $id = DB::table('boxes')->insertGetId([
            'product_id' => $this->shoes->id, 'box_code' => 'B' . uniqid(), 'items_total' => 12, 'items_remaining' => $remaining,
            'status' => $remaining >= 12 ? 'full' : 'partial', 'location_type' => $where, 'location_id' => $shopId ?? ($where === 'shop' ? $this->shopId : $this->warehouseId),
            'received_by' => $this->seller->id, 'received_at' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Box::find($id);
    }

    private function sell(Box $box, int $qty, int $browserPrice = 1): \App\Models\Sale
    {
        $this->actingAs($this->seller);

        return (new SaleService())->createMixedSale([
            'shop_id'  => $this->shopId,
            'payments' => [['method' => 'cash', 'amount' => 0, 'reference' => null]],
            'items'    => [['product_id' => $this->shoes->id, 'source' => 'shop', 'source_id' => $this->shopId, 'mode' => 'loose_box',
                'box_id' => $box->id, 'qty' => $qty, 'price' => $browserPrice, 'items_per_box' => 12, 'price_modified' => false]],
        ]);
    }

    public function test_an_opened_box_sells_by_the_piece_when_single_pieces_are_off(): void
    {
        $this->shoes->update(['category_id' => app(SettingsService::class)->individualSaleCategoryIds()[0]]);
        $box = $this->box(10);
        $service = app(\App\Services\Sales\LooseBoxService::class);
        $this->assertFalse($service->isLooseBox($box->fresh()));   // single pieces on: sold from the product card

        $this->shoes->update(['sell_single_pieces' => false]);     // packs only
        $this->assertTrue($service->isLooseBox($box->fresh()));
        $this->assertSame([$box->id], $service->forShop($this->shopId)->pluck('id')->all());

        $this->sell($box, 3, 5000);
        $this->assertSame(7, (int) $box->fresh()->items_remaining);
    }

    public function test_only_opened_boxes_of_box_only_products_are_loose(): void
    {
        $svc = app(LooseBoxService::class);
        $open = $this->box(7);
        $sealed = $this->box(12);

        $this->assertTrue($svc->isLooseBox($open));
        $this->assertFalse($svc->isLooseBox($sealed));
        $this->assertSame([$open->id], $svc->forShop($this->shopId)->pluck('id')->all());
        $this->assertSame(5000, $svc->piecePrice($open));   // 60,000 ÷ 12
    }

    public function test_pieces_sell_at_the_boxs_price_not_the_browsers_and_never_open_a_sealed_box(): void
    {
        $open = $this->box(7);
        $sealed = $this->box(12);

        $sale = $this->sell($open, 3);

        $line = $sale->items()->firstOrFail();
        $this->assertSame(15000, (int) $sale->total);
        $this->assertSame(5000, (int) $line->actual_unit_price);
        $this->assertSame(3, (int) $line->quantity_sold);
        $this->assertFalse((bool) $line->is_full_box);
        $this->assertFalse((bool) $line->price_was_modified);
        $this->assertNull($line->special_kind);   // a normal, returnable line
        $this->assertSame(4, (int) $open->fresh()->items_remaining);
        $this->assertSame(12, (int) $sealed->fresh()->items_remaining);
        $this->assertSame('full', $sealed->fresh()->status->value);
    }

    public function test_cannot_sell_more_than_the_box_holds_or_from_a_sealed_box(): void
    {
        $open = $this->box(2);
        try {
            $this->sell($open, 3);
            $this->fail('more pieces than the box holds');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Only 2', $e->getMessage());
        }

        $this->expectException(\DomainException::class);
        $this->sell($this->box(12), 1);
    }

    public function test_a_managers_price_is_used_and_notifies_the_owner(): void
    {
        $open = $this->box(7);
        app(LooseBoxService::class)->setPiecePrice($open, 4500, $this->seller);

        $this->assertSame(4500, (int) $open->fresh()->loose_piece_price);
        $alert = Alert::where('entity_type', 'box')->where('entity_id', $open->id)->where('user_id', $this->owner->id)->first();
        $this->assertNotNull($alert);
        $this->assertStringContainsString('4,500', $alert->message);

        $sale = $this->sell($open->fresh(), 2);
        $this->assertSame(9000, (int) $sale->total);

        // Owner's own change: no alert to themselves; back to automatic
        $before = Alert::where('entity_type', 'box')->count();
        app(LooseBoxService::class)->setPiecePrice($open->fresh(), null, $this->owner);
        $this->assertNull($open->fresh()->loose_piece_price);
        $this->assertSame($before, Alert::where('entity_type', 'box')->count());
    }

    public function test_a_manager_cannot_price_another_shops_box(): void
    {
        $theirs = $this->box(5, $this->otherShopId);
        $this->expectException(\DomainException::class);
        app(LooseBoxService::class)->setPiecePrice($theirs, 4000, $this->seller);
    }

    public function test_page_lets_managers_price_their_own_shop_only(): void
    {
        $mine = $this->box(7);
        $theirs = $this->box(5, $this->otherShopId);

        Livewire::actingAs($this->seller)->test(LooseBoxes::class)
            ->assertSee($mine->box_code)->assertDontSee($theirs->box_code)
            ->call('openPiece', $mine->id)->assertSet('piecePrice', '5000')
            ->set('piecePrice', '4800')->call('savePiece')->assertSet('pieceId', null);
        $this->assertSame(4800, (int) $mine->fresh()->loose_piece_price);

        Livewire::actingAs($this->seller)->test(LooseBoxes::class)
            ->call('openPiece', $theirs->id)->assertSet('pieceId', null);

        Livewire::actingAs($this->owner)->test(LooseBoxes::class)
            ->assertSee($mine->box_code)->assertSee($theirs->box_code);
    }

    public function test_pos_sells_some_pieces_of_a_loose_box_from_its_modal(): void
    {
        $open = $this->box(3);

        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class);
        $this->assertSame([$open->id], collect($pos->get('looseBoxes'))->pluck('id')->all());

        $pos->call('openLooseBox', $open->id)->assertSet('looseBoxId', $open->id)->assertSet('loosePrice', 5000)
            ->set('looseQty', 2)->call('confirmLooseBox')->assertSet('looseBoxId', null);
        $line = collect($pos->get('cart'))->firstWhere('mode', 'loose_box');
        $this->assertSame(2, $line['qty']);
        $this->assertSame(10000, $line['line_total']);

        // the pencil reopens it; more than the box holds is refused
        $pos->call('openEditItem', 0)->assertSet('looseBoxId', $open->id)->assertSet('looseQty', 2)
            ->set('looseQty', 4)->call('confirmLooseBox');
        $this->assertSame(2, collect($pos->get('cart'))->firstWhere('mode', 'loose_box')['qty']);
        $this->assertCount(1, $pos->get('cart'), 'one line per loose box');
    }

    public function test_pos_sells_the_whole_loose_box_as_one_line(): void
    {
        $open = $this->box(7);

        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class)
            ->call('openLooseBox', $open->id)->set('looseWhole', true)->assertSet('loosePrice', 35000)
            ->call('confirmLooseBox');
        $line = $pos->get('cart')[0];
        $this->assertTrue($line['whole']);
        $this->assertSame(7, $line['unit_size']);
        $this->assertSame(35000, $line['line_total']);

        $this->actingAs($this->seller);
        $sale = (new \App\Services\Sales\SaleService())->createMixedSale([
            'shop_id' => $this->shopId, 'payments' => [['method' => 'cash', 'amount' => 35000, 'reference' => null]],
            'items' => [$line + ['source_id' => $this->shopId]],
        ]);
        $item = $sale->items()->first();
        $this->assertSame(7, (int) $item->quantity_sold);
        $this->assertSame('Loose box', $item->sell_unit_name);
        $this->assertSame(35000, (int) $item->line_total);
        $this->assertSame(0, (int) $open->fresh()->items_remaining);
        $this->assertFalse($item->isSpecialSale(), 'a loose box can still be returned');
    }

    public function test_a_lower_price_needs_a_reason_and_big_cuts_wait_for_the_owner(): void
    {
        app(\App\Services\SettingsService::class)->set('price_override_threshold', 20);
        $open = $this->box(10);

        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class)
            ->call('openLooseBox', $open->id)->set('looseQty', 2)->set('loosePrice', 4500)
            ->call('confirmLooseBox')->assertHasErrors('looseReason');
        $this->assertCount(0, $pos->get('cart'));

        $pos->set('looseReason', 'Faded colour')->call('confirmLooseBox');
        $line = $pos->get('cart')[0];
        $this->assertTrue($line['price_modified']);
        $this->assertFalse($line['requires_owner_approval'], '10% off is within the threshold');

        $pos->call('openLooseBox', $open->id)->set('loosePrice', 3000)->set('looseReason', 'Old stock')->call('confirmLooseBox');
        $this->assertTrue($pos->get('cart')[0]['requires_owner_approval'], '40% off waits for the owner');

        // the sale records the change
        $this->actingAs($this->seller);
        $sale = (new \App\Services\Sales\SaleService())->createMixedSale([
            'shop_id' => $this->shopId, 'payments' => [['method' => 'cash', 'amount' => 9000, 'reference' => null]],
            'items' => [['product_id' => $open->product_id, 'source' => 'shop', 'source_id' => $this->shopId, 'mode' => 'loose_box',
                'box_id' => $open->id, 'qty' => 2, 'price' => 4500, 'items_per_box' => 12, 'price_modified' => true, 'price_modification_reason' => 'Faded colour']],
        ]);
        $this->assertTrue((bool) $sale->has_price_override);
        $this->assertSame(9000, (int) $sale->items()->first()->line_total);
    }

    public function test_box_only_products_show_only_sealed_boxes_and_vanish_without_one(): void
    {
        $open = $this->box(5);
        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class);
        $this->assertNull(collect($pos->get('shopStock'))->firstWhere('id', $open->product_id), 'only an opened box: no product card');

        $this->box(12);
        $this->box(12);
        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class);
        $card = collect($pos->get('shopStock'))->firstWhere('id', $open->product_id);
        $this->assertSame(2, $card['stock']['full_boxes'], 'the card counts sealed boxes; the opened one is a loose box');
        $this->assertSame([$open->id], collect($pos->get('looseBoxes'))->pluck('id')->all());
    }

    public function test_a_loose_box_opened_at_the_warehouse_sells_from_the_pos_and_waits_for_hand_over(): void
    {
        $whLoose = $this->box(9, null, 'warehouse');     // e.g. opened for an exchange
        $this->box(12, null, 'warehouse');               // sealed: stays a normal box

        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class);
        $row = collect($pos->get('looseBoxes'))->firstWhere('id', $whLoose->id);
        $this->assertNotNull($row, 'the warehouse loose box is listed');
        $this->assertSame('warehouse', $row['source']);

        $pos->call('openLooseBox', $whLoose->id)->set('looseQty', 4)->call('confirmLooseBox');
        $line = $pos->get('cart')[0];
        $this->assertSame('warehouse', $line['source']);
        $this->assertSame($this->warehouseId, (int) $line['source_id']);

        $this->actingAs($this->seller);
        $sale = (new SaleService())->createMixedSale([
            'shop_id' => $this->shopId, 'source_warehouse_id' => $this->warehouseId, 'fulfillment_method' => 'pickup',
            'payments' => [['method' => 'cash', 'amount' => 20000, 'reference' => null]],
            'items' => [$line],
        ]);
        $this->assertSame('pending', $sale->fulfillment_status, 'the warehouse hands it over');
        $this->assertSame(5, (int) $whLoose->fresh()->items_remaining);
        $this->assertSame(20000, (int) $sale->total);
    }

    public function test_the_owner_sees_warehouse_loose_boxes_on_the_loose_boxes_page(): void
    {
        $whLoose = $this->box(9, null, 'warehouse');

        Livewire::actingAs($this->owner)->test(LooseBoxes::class)->assertSee($whLoose->box_code)
            ->set('shopFilter', 'w' . $this->warehouseId)->assertSee($whLoose->box_code);
        Livewire::actingAs($this->seller)->test(LooseBoxes::class)->assertDontSee($whLoose->box_code);
    }
}
