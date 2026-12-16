<?php

namespace Tests\Feature\Inventory;

use App\Enums\DispositionType;
use App\Livewire\Shop\DamagedGoods\DamagedGoodsList;
use App\Models\Alert;
use App\Models\DailySession;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\User;
use App\Services\Analytics\FinanceAnalyticsService;
use App\Services\Inventory\DamagedRecoveryService;
use App\Services\Inventory\StockLossFigures;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Recorded damage leaves stock, can be decided, and counts as a loss in profit. */
class DamageStockAndLossTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $manager;
    private User $owner;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $now = now()->toDateTimeString();
        $wh = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->shopId = DB::table('shops')->insertGetId(['name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'default_warehouse_id' => $wh, 'created_at' => $now, 'updated_at' => $now]);
        $this->manager = User::forceCreate(['name' => 'Mgr', 'email' => "m$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId]);
        $this->owner = User::forceCreate(['name' => 'Own', 'email' => "o$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false, 'role' => 'owner']);
        DailySession::forceCreate(['shop_id' => $this->shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->manager->id, 'opened_at' => now()]);
        $cat = DB::table('categories')->insertGetId(['name' => "C $u", 'code' => 'K' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->product = Product::forceCreate(['sku' => 'P' . $u, 'name' => "Prod $u", 'items_per_box' => 10, 'category_id' => $cat,
            'purchase_price' => 3000, 'selling_price' => 5000, 'box_selling_price' => 50000, 'is_active' => true, 'low_stock_threshold' => 1, 'reorder_point' => 2]);
        foreach ([10, 4] as $pieces) {
            DB::table('boxes')->insert(['product_id' => $this->product->id, 'box_code' => 'B' . uniqid(), 'items_total' => 10, 'items_remaining' => $pieces,
                'status' => $pieces === 10 ? 'full' : 'partial', 'location_type' => 'shop', 'location_id' => $this->shopId,
                'received_by' => $this->manager->id, 'received_at' => '2026-01-01', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private function inStock(): int
    {
        return (int) DB::table('boxes')->where('product_id', $this->product->id)->whereIn('status', ['full', 'partial'])->sum('items_remaining');
    }

    private function recordDamage(int $pieces = 6, ?User $by = null): DamagedGood
    {
        Livewire::actingAs($by ?? $this->manager)->test(DamagedGoodsList::class)
            ->call('openRecordForm')->set('recordLocationId', "shop:{$this->shopId}")->set('recordProductId', $this->product->id)
            ->set('recordQuantity', (string) $pieces)->call('saveRecord')->assertHasNoErrors();

        return DamagedGood::where('product_id', $this->product->id)->latest('id')->firstOrFail();
    }

    private function losses(): int
    {
        return app(StockLossFigures::class)->total($this->shopId, now()->subDay(), now()->addDay());
    }

    public function test_recorded_damage_leaves_stock_opened_boxes_first_and_the_owner_is_told(): void
    {
        $this->recordDamage(6);

        $this->assertSame(8, $this->inStock());
        $this->assertEquals([0, 8], DB::table('boxes')->where('product_id', $this->product->id)->orderBy('items_remaining')->pluck('items_remaining')->all());
        $this->assertSame(1, Alert::where('user_id', $this->owner->id)->where('title', 'Damage Recorded')->count());
    }

    public function test_more_than_is_in_stock_is_refused(): void
    {
        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)
            ->call('openRecordForm')->set('recordProductId', $this->product->id)->set('recordQuantity', '15')
            ->call('saveRecord')->assertHasErrors('recordQuantity');

        $this->assertSame(14, $this->inStock());
    }

    public function test_pieces_that_are_fine_come_back_once_and_the_loss_goes_down(): void
    {
        $record = $this->recordDamage(6);
        $this->assertSame(18000, $this->losses());          // 6 x 3,000 at cost

        app(DamagedRecoveryService::class)->recover($record, 2, $this->owner);

        $this->assertSame(10, $this->inStock());
        $this->assertSame(12000, $this->losses());
    }

    public function test_an_older_record_whose_pieces_are_still_in_stock_takes_them_out_when_decided(): void
    {
        $record = DamagedGood::create(['damage_reference' => 'DG-' . uniqid(), 'source_type' => 'manual', 'product_id' => $this->product->id,
            'quantity_damaged' => 5, 'location_type' => 'shop', 'location_id' => $this->shopId, 'disposition' => DispositionType::PENDING,
            'estimated_loss' => 25000, 'damage_description' => 'old', 'recorded_by' => $this->manager->id, 'recorded_at' => now()]);
        $record->forceFill(['pieces_in_stock' => 5])->save();

        // Two turn out fine: they were never taken out, so nothing is added
        app(DamagedRecoveryService::class)->recover($record, 2, $this->owner);
        $this->assertSame(14, $this->inStock());

        Livewire::actingAs($this->owner)->test(DamagedGoodsList::class)
            ->call('openDispositionModal', $record->id)->set('dispositionDecision', 'write_off')->call('saveDisposition')->assertHasNoErrors();

        $this->assertSame(11, $this->inStock());
        $this->assertSame(0, (int) $record->fresh()->pieces_in_stock);
    }

    public function test_back_to_the_supplier_opens_a_claim_to_follow_up(): void
    {
        $record = $this->recordDamage(3);

        Livewire::actingAs($this->owner)->test(DamagedGoodsList::class)
            ->call('openDispositionModal', $record->id)->set('dispositionDecision', 'return_to_supplier')->call('saveDisposition')->assertHasNoErrors();

        $this->assertTrue($record->fresh()->hasOpenClaim());
    }

    public function test_the_shop_manager_decides_damage_at_their_shop_and_the_owner_is_told(): void
    {
        $record = $this->recordDamage(2);

        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)
            ->assertDontSee('Waiting for the owner')
            ->call('openDispositionModal', $record->id)->assertDontSee('Send back for credit')
            ->set('dispositionDecision', 'write_off')->call('saveDisposition')->assertHasNoErrors();

        $this->assertSame(DispositionType::WRITE_OFF, $record->fresh()->disposition);
        $this->assertSame(1, Alert::where('user_id', $this->owner->id)->where('title', 'Damaged Goods Decided')->count());
    }

    public function test_a_manager_cannot_take_an_owner_only_decision(): void
    {
        $record = $this->recordDamage(2);

        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)
            ->call('openDispositionModal', $record->id)->set('dispositionDecision', 'return_to_supplier')
            ->call('saveDisposition')->assertForbidden();

        $this->assertTrue($record->fresh()->isPending());
    }

    public function test_profit_reports_take_the_stock_loss_off(): void
    {
        $this->recordDamage(6);
        $today = business_today()->toDateString();
        $finance = app(FinanceAnalyticsService::class);

        $statement = $finance->getIncomeStatement($today, $today, "shop:{$this->shopId}");
        $this->assertSame(18000, $statement['stock_losses']);
        $this->assertSame(-18000, $statement['operating_profit']);
        $this->assertSame(-18000, $finance->getNetOperatingResult($today, $today, "shop:{$this->shopId}")['net_result']);
    }
}
