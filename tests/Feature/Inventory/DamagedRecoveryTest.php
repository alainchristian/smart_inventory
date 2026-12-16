<?php

namespace Tests\Feature\Inventory;

use App\Enums\DispositionType;
use App\Livewire\Shop\DamagedGoods\DamagedGoodsList;
use App\Models\Box;
use App\Models\DailySession;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\DamagedRecoveryService;
use App\Services\Sales\LooseBoxService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Damaged goods "Some pieces are fine": good pieces go back into stock as an opened box. */
class DamagedRecoveryTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $seller;
    private User $owner;
    private Product $shoes;   // box-only, 12 per box

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $now = now()->toDateTimeString();
        $wh = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->shopId = DB::table('shops')->insertGetId([
            'name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'default_warehouse_id' => $wh, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->seller = User::forceCreate(['name' => 'Seller', 'email' => "dr$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId]);
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => "dro$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false, 'role' => 'owner']);
        DailySession::forceCreate(['shop_id' => $this->shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->seller->id, 'opened_at' => now()]);
        $cat = DB::table('categories')->insertGetId(['name' => "Shoes $u", 'code' => 'K' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        app(SettingsService::class)->set('allow_individual_item_sales', false);   // everything by full box
        $this->shoes = Product::forceCreate(['sku' => 'SH' . $u, 'name' => "Shoe $u", 'items_per_box' => 12, 'category_id' => $cat,
            'purchase_price' => 3000, 'selling_price' => 5000, 'box_selling_price' => 60000, 'is_active' => true, 'low_stock_threshold' => 1, 'reorder_point' => 2]);
    }

    private function record(int $qty, ?int $boxId = null, string $source = 'manual'): DamagedGood
    {
        return DamagedGood::create([
            'damage_reference' => 'DG-' . uniqid(), 'source_type' => $source, 'product_id' => $this->shoes->id,
            'quantity_damaged' => $qty, 'box_id' => $boxId, 'location_type' => 'shop', 'location_id' => $this->shopId,
            'disposition' => DispositionType::PENDING, 'estimated_loss' => $qty * 5000, 'damage_description' => 'Scuffed',
            'recorded_by' => $this->seller->id, 'recorded_at' => now(),
        ]);
    }

    public function test_good_pieces_become_a_loose_box_and_the_loss_shrinks(): void
    {
        $dg = $this->record(5);

        app(DamagedRecoveryService::class)->recover($dg, 3, $this->owner);

        $dg->refresh();
        $this->assertSame(2, (int) $dg->quantity_damaged);
        $this->assertSame(10000, (int) $dg->estimated_loss);
        $this->assertSame(3, $dg->pieces_recovered);
        $this->assertSame(15000, $dg->loss_recovered);
        $this->assertSame(DispositionType::PENDING, $dg->disposition);   // the rest still to decide

        $box = Box::find($dg->recovered_box_id);
        $this->assertSame('partial', $box->status->value);
        $this->assertSame(3, (int) $box->items_remaining);
        $this->assertSame(12, (int) $box->items_total);
        $this->assertSame($this->shopId, (int) $box->location_id);
        $this->assertStringContainsString($dg->damage_reference, $box->short_reason);

        // Box-only product: it shows under Loose boxes, sold by the piece
        $this->assertTrue(app(LooseBoxService::class)->isLooseBox($box));

        // The rest comes back later into the same box; the record is then fully restocked
        app(DamagedRecoveryService::class)->recover($dg->fresh(), 2, $this->owner);
        $dg->refresh();
        $this->assertSame(DispositionType::RESTOCKED, $dg->disposition);
        $this->assertSame(0, (int) $dg->quantity_damaged);
        $this->assertSame(0, (int) $dg->estimated_loss);
        $this->assertSame(5, (int) $box->fresh()->items_remaining);
        $this->assertSame(1, Box::where('product_id', $this->shoes->id)->count());
    }

    public function test_the_damaged_box_itself_is_reused(): void
    {
        $boxId = DB::table('boxes')->insertGetId([
            'product_id' => $this->shoes->id, 'box_code' => 'B' . uniqid(), 'items_total' => 12, 'items_remaining' => 12,
            'status' => 'damaged', 'location_type' => 'shop', 'location_id' => $this->shopId,
            'received_by' => $this->seller->id, 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $dg = $this->record(12, $boxId, 'transfer');

        app(DamagedRecoveryService::class)->recover($dg, 12, $this->owner);

        $box = Box::find($boxId);
        $this->assertSame('full', $box->status->value);
        $this->assertSame(12, (int) $box->items_remaining);
        $this->assertSame($boxId, $dg->fresh()->recovered_box_id);
        $this->assertSame(1, Box::where('product_id', $this->shoes->id)->count());
    }

    private function otherShopManager(): User
    {
        $id = DB::table('shops')->insertGetId(['name' => 'Other ' . uniqid(), 'code' => 'O' . substr(uniqid(), -7), 'created_at' => now(), 'updated_at' => now()]);

        return User::forceCreate(['name' => 'Other seller', 'email' => 'os' . uniqid() . '@example.test', 'password' => 'x', 'is_active' => true,
            'must_change_password' => false, 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $id]);
    }

    public function test_rules(): void
    {
        $svc = app(DamagedRecoveryService::class);

        foreach ([
            [$this->record(4), 2, $this->otherShopManager(), 'owner'],
            [$this->record(4), 5, $this->owner, 'between 1 and 4'],
            [$this->record(4, null, 'transfer_lost'), 1, $this->owner, 'lost'],
        ] as [$dg, $n, $who, $msg]) {
            try {
                $svc->recover($dg, $n, $who);
                $this->fail("expected refusal: $msg");
            } catch (\DomainException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }

        $decided = $this->record(2);
        $decided->update(['disposition' => DispositionType::WRITE_OFF]);
        $this->expectException(\DomainException::class);
        $svc->recover($decided, 1, $this->owner);
    }

    public function test_page_recovers_and_another_shop_cannot_decide(): void
    {
        $dg = $this->record(5);

        Livewire::actingAs($this->owner)->test(DamagedGoodsList::class)
            ->call('openDispositionModal', $dg->id)
            ->set('dispositionDecision', 'recover')->set('goodPieces', '4')
            ->call('saveDisposition')->assertHasNoErrors()->assertSet('showDispositionModal', false);
        $this->assertSame(1, (int) $dg->fresh()->quantity_damaged);

        Livewire::actingAs($this->otherShopManager())->test(DamagedGoodsList::class)
            ->call('openRecordForm')->call('openDispositionModal', $dg->id)->assertForbidden();
    }
}
