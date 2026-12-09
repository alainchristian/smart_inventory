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
        $c = Livewire::actingAs($this->manager)->test(DamagedGoodsList::class);
        foreach (['broken', 'expired'] as $cause) {
            $c->call('openRecordForm')->set('recordProductId', $this->product->id)->set('recordQuantity', '2')
                ->set('recordEstimatedLoss', '10000')->set('recordCause', $cause)->call('saveRecord')->assertHasNoErrors();
        }
        $this->assertEqualsCanonicalizing(['broken', 'expired'],
            DamagedGood::where('location_id', $this->shopId)->where('source_type', 'manual')->pluck('damage_cause')->all());
    }

    public function test_a_returns_record_never_shows_here(): void
    {
        $this->record('return');

        Livewire::actingAs($this->manager)->test(DamagedGoodsList::class)->assertDontSee('1 record');
    }
}
