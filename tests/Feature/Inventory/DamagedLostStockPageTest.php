<?php

namespace Tests\Feature\Inventory;

use App\Enums\DispositionType;
use App\Livewire\Shop\DamagedGoods\DamagedGoodsList;
use App\Models\DailySession;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Damaged & Lost Stock: cause, who handled it, cost vs selling loss, follow-up. */
class DamagedLostStockPageTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $manager;
    private User $owner;
    private Product $product;
    private int $transferId;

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
        $this->transferId = DB::table('transfers')->insertGetId([
            'transfer_number' => 'TR-' . $u, 'from_warehouse_id' => $wh, 'to_shop_id' => $this->shopId, 'status' => 'received',
            'requested_by' => $this->manager->id, 'requested_at' => $now, 'handed_to_name' => 'Driver Jean',
            'transporter_id' => DB::table('transporters')->insertGetId(['name' => "Trans $u", 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function stock(string $type, int $id, int $pieces = 10): void
    {
        DB::table('boxes')->insert(['product_id' => $this->product->id, 'box_code' => 'B' . uniqid(), 'items_total' => 10, 'items_remaining' => $pieces,
            'status' => $pieces >= 10 ? 'full' : 'partial', 'location_type' => $type, 'location_id' => $id,
            'received_by' => $this->manager->id, 'received_at' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function record(string $source, ?string $cause = null, array $extra = []): DamagedGood
    {
        return DamagedGood::create($extra + [
            'damage_reference' => 'DG-' . uniqid(), 'source_type' => $source, 'damage_cause' => $cause, 'source_id' => str_starts_with($source, 'transfer') ? $this->transferId : null,
            'product_id' => $this->product->id, 'quantity_damaged' => 4, 'location_type' => 'shop', 'location_id' => $this->shopId,
            'disposition' => DispositionType::PENDING, 'estimated_loss' => 20000, 'damage_description' => 'x',
            'recorded_by' => $this->manager->id, 'recorded_at' => now(),
        ]);
    }

    public function test_cause_comes_from_the_source_or_the_recorded_reason(): void
    {
        $this->assertSame('transit_damage', $this->record('transfer')->cause());
        $this->assertSame('lost_in_transit', $this->record('transfer_lost')->cause());
        $this->assertSame('expired', $this->record('manual', 'expired')->cause());
        $this->assertSame('other', $this->record('manual')->cause());       // older rows without a reason
    }

    public function test_page_shows_cause_and_the_transporter_and_filters_by_cause(): void
    {
        $this->record('transfer_lost');
        $this->record('manual', 'broken');

        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)
            ->assertSee('Damaged &amp; Lost Stock', false)
            ->assertSee('Lost in transit')->assertSee('Broken in store')
            ->assertSee('Driver Jean')
            ->call('setCauseFilter', 'lost_in_transit')
            ->assertSee('Lost in transit')->assertDontSee('Broken in store</span>', false);
    }

    public function test_cost_is_for_the_owner_only(): void
    {
        $this->record('manual', 'broken');   // 4 pcs x 3,000 = 12,000 cost; 20,000 value

        Livewire::actingAs($this->owner)->test(DamagedGoodsList::class)->set('locationFilter', (string) $this->shopId)
            ->assertSee('At cost')->assertSee('12,000');
        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)
            ->assertDontSee('At cost')->assertDontSee('12,000');
    }

    public function test_net_loss_takes_recovered_money_off(): void
    {
        $this->record('manual', 'broken', ['loss_recovered' => 5000]);

        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)
            ->assertSee('Net loss')->assertSee('15,000');
    }

    public function test_follow_up_lists_repairs_and_open_claims_and_records_the_return(): void
    {
        $repair = $this->record('manual', 'broken', ['disposition' => DispositionType::REPAIR, 'repair_sent_at' => now()]);
        $this->record('manual', 'expired');   // still pending: not a follow-up

        $c = Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)->call('setDispositionFilter', 'follow');
        $c->assertSee('At repair since');

        $c->call('openFollow', $repair->id)->set('followAmount', '1500')->call('saveFollow')->assertHasNoErrors();
        $repair->refresh();
        $this->assertNotNull($repair->repair_returned_at);
        $this->assertSame(DispositionType::PENDING, $repair->disposition);
    }

    public function test_a_manager_cannot_settle_a_supplier_claim(): void
    {
        $claim = $this->record('manual', 'broken', ['disposition' => DispositionType::RETURN_TO_SUPPLIER, 'claim_status' => 'open']);

        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)->call('openFollow', $claim->id)->assertForbidden();
    }

    public function test_recording_damage_keeps_the_cause_and_does_not_mix_causes(): void
    {
        $this->stock('shop', $this->shopId);
        $c = Livewire::actingAs($this->manager)->test(DamagedGoodsList::class);
        foreach (['broken', 'expired'] as $cause) {
            $c->call('openRecordForm')->set('recordProductId', $this->product->id)->set('recordQuantity', '2')
                ->set('recordCause', $cause)->call('saveRecord')->assertHasNoErrors();
        }
        $this->assertEqualsCanonicalizing(['broken', 'expired'],
            DamagedGood::where('location_id', $this->shopId)->where('source_type', 'manual')->pluck('damage_cause')->all());
    }

    public function test_a_returns_record_never_shows_here(): void
    {
        $this->record('return');

        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)->assertDontSee('1 record');
    }

    public function test_the_loss_is_worked_out_from_the_product_and_quantity(): void
    {
        $this->stock('shop', $this->shopId);

        $c = Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)->call('openRecordForm')
            ->set('recordProductId', $this->product->id)->set('recordQuantity', '4');
        $this->assertSame(20000, $c->instance()->recordEstimate);       // 4 x 5,000 selling price
        $c->set('recordQuantity', '7');
        $this->assertSame(35000, $c->instance()->recordEstimate);

        $c->call('saveRecord')->assertHasNoErrors();
        $this->assertSame(35000, (int) DamagedGood::where('source_type', 'manual')->where('location_id', $this->shopId)->value('estimated_loss'));
    }

    public function test_clicking_the_product_field_lists_only_what_is_in_stock_here(): void
    {
        $this->stock('shop', $this->shopId, 6);
        $other = Product::forceCreate(['sku' => 'Z' . uniqid(), 'name' => 'Not stocked here', 'items_per_box' => 10, 'category_id' => $this->product->category_id,
            'purchase_price' => 1, 'selling_price' => 2, 'box_selling_price' => 20, 'is_active' => true, 'low_stock_threshold' => 1, 'reorder_point' => 2]);

        $c = Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)->call('openRecordForm')->call('searchRecordProduct');
        $c->assertSet('showProductDropdown', true)->assertSee('6 in stock')->assertDontSee($other->name);
        $c->set('recordProductSearch', 'zzzz-nothing')->assertSee('Nothing in stock here');

        // a product that is not held here cannot be recorded
        $c->set('recordProductId', $other->id)->set('recordQuantity', '1')->call('saveRecord')->assertHasErrors('recordProductId');
    }

    public function test_the_warehouse_records_its_own_damage_and_the_owner_can_pick_a_warehouse(): void
    {
        $wh = (int) DB::table('shops')->where('id', $this->shopId)->value('default_warehouse_id');
        $this->stock('warehouse', $wh);
        $whMgr = User::forceCreate(['name' => 'WM', 'email' => 'wm' . uniqid() . '@example.test', 'password' => 'x', 'is_active' => true,
            'must_change_password' => false, 'role' => 'warehouse_manager', 'location_type' => 'warehouse', 'location_id' => $wh]);

        $this->actingAs($whMgr)->get(route('warehouse.damaged-goods.index'))->assertOk()->assertSee('Damaged &amp; Lost Stock', false);

        Livewire::actingAs($whMgr)->test(DamagedGoodsList::class)->call('openRecordForm')
            ->set('recordProductId', $this->product->id)->set('recordQuantity', '2')->call('saveRecord')->assertHasNoErrors();
        $rec = DamagedGood::where('location_type', 'warehouse')->where('location_id', $wh)->first();
        $this->assertNotNull($rec);
        $this->assertSame(10000, (int) $rec->estimated_loss);

        // the owner picks the warehouse from the same list
        Livewire::actingAs($this->owner)->test(DamagedGoodsList::class)->call('openRecordForm')
            ->set('recordLocationId', "warehouse:$wh")->call('searchRecordProduct')->assertSee('10 in stock');
    }
}
