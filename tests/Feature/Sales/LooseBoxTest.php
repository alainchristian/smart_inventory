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
    private User $seller;
    private User $owner;
    private Product $shoes;   // box-only category, 12 per box, box 60,000 → 5,000 a piece, cost 3,000

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $now = now()->toDateTimeString();
        $wh = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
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

    private function box(int $remaining, ?int $shopId = null): Box
    {
        $id = DB::table('boxes')->insertGetId([
            'product_id' => $this->shoes->id, 'box_code' => 'B' . uniqid(), 'items_total' => 12, 'items_remaining' => $remaining,
            'status' => $remaining >= 12 ? 'full' : 'partial', 'location_type' => 'shop', 'location_id' => $shopId ?? $this->shopId,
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

    public function test_pos_lists_loose_boxes_and_adds_pieces(): void
    {
        $open = $this->box(3);

        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class);
        $this->assertSame([$open->id], collect($pos->get('looseBoxes'))->pluck('id')->all());

        $pos->call('addLooseBox', $open->id)->call('addLooseBox', $open->id);
        $line = collect($pos->get('cart'))->firstWhere('mode', 'loose_box');
        $this->assertSame(2, $line['qty']);
        $this->assertSame(10000, $line['line_total']);

        $pos->call('addLooseBox', $open->id)->call('addLooseBox', $open->id);   // 4th piece: only 3 in the box
        $this->assertSame(3, collect($pos->get('cart'))->firstWhere('mode', 'loose_box')['qty']);

        $pos->call('addLooseBox', $open->id, -3);
        $this->assertNull(collect($pos->get('cart'))->firstWhere('mode', 'loose_box'));
    }
}
