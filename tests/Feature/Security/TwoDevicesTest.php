<?php

namespace Tests\Feature\Security;

use App\Services\Returns\ReturnService;
use App\Services\DayClose\ExpenseRequestService;
use App\Models\ReturnModel;
use App\Enums\ReturnReason;
use App\Livewire\Shop\Sales\UnifiedPos;
use App\Models\Box;
use App\Models\DailySession;
use App\Models\ExpenseRequest;
use App\Models\HeldSale;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\Transfer;
use App\Models\User;
use App\Services\DayClose\DailySessionService;
use App\Services\Inventory\TransferService;
use App\Services\Sales\SaleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The same thing done from two devices (or by two people): the second one holds
 * an out-of-date copy and must be refused. Also checks that stock picked for a
 * sale is locked. Runs on smart_inventory_test only.
 */
class TwoDevicesTest extends TestCase
{
    use DatabaseTransactions;

    private int $warehouseId;
    private Shop $shop;
    private int $productId;
    private User $owner;
    private User $seller;
    private User $whMgr;
    private DailySession $day;

    protected function setUp(): void
    {
        parent::setUp();

        $u   = uniqid();
        $now = now()->toDateTimeString();

        $this->warehouseId = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->shop = Shop::forceCreate(['name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'default_warehouse_id' => $this->warehouseId]);

        $user = fn ($role, $email, $locType = null, $locId = null) => User::forceCreate([
            'name' => ucfirst($role), 'email' => $email . $u . '@example.test', 'password' => bcrypt('x'), 'is_active' => true,
            'must_change_password' => false, 'role' => $role, 'location_type' => $locType, 'location_id' => $locId,
        ]);
        $this->owner  = $user('owner', 'o');
        $this->seller = $user('shop_manager', 's', 'shop', $this->shop->id);
        $this->whMgr  = $user('warehouse_manager', 'w', 'warehouse', $this->warehouseId);

        $category = DB::table('categories')->insertGetId(['name' => "Cat $u", 'code' => 'C' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->productId = DB::table('products')->insertGetId([
            'category_id' => $category, 'sku' => 'SKU' . $u, 'name' => "Shoe $u", 'items_per_box' => 10, 'is_active' => true,
            'purchase_price' => 1000, 'selling_price' => 3000, 'box_selling_price' => 28000, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->day = DailySession::forceCreate([
            'shop_id' => $this->shop->id, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->seller->id, 'opened_at' => now(),
        ]);
    }

    private function boxes(string $locType, int $locId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('boxes')->insert([
                'product_id' => $this->productId, 'box_code' => 'TD' . uniqid() . $i, 'items_total' => 10, 'items_remaining' => 10,
                'status' => 'full', 'location_type' => $locType, 'location_id' => $locId,
                'received_by' => $this->owner->id, 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function refused(callable $secondDevice): void
    {
        try {
            $secondDevice();
        } catch (\Exception $e) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The second device was allowed to do it again.');
    }

    private function saleData(string $source): array
    {
        return [
            'shop_id'  => $this->shop->id,
            'payments' => [['method' => 'cash', 'amount' => 28000, 'reference' => null]],
            'items'    => [[
                'product_id' => $this->productId, 'source' => $source, 'source_id' => $source === 'shop' ? $this->shop->id : $this->warehouseId,
                'mode' => 'box', 'qty' => 1, 'items_per_box' => 10, 'price' => 28000, 'price_modified' => false,
            ]],
            'source_warehouse_id' => $source === 'warehouse' ? $this->warehouseId : null,
            'fulfillment_method'  => $source === 'warehouse' ? 'pickup' : null,
        ];
    }

    public function test_a_warehouse_box_picked_for_a_sale_is_locked_and_numbering_waits_its_turn(): void
    {
        $this->boxes('warehouse', $this->warehouseId, 2);
        $this->actingAs($this->seller);

        DB::enableQueryLog();
        app(SaleService::class)->createMixedSale($this->saleData('warehouse'));
        $sql = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertTrue($sql->contains(fn ($q) => str_contains($q, 'from "boxes"') && str_contains($q, 'for update')), 'box rows locked');
        $this->assertTrue($sql->contains(fn ($q) => str_contains($q, 'pg_advisory_xact_lock')), 'sale number serialised');
    }

    public function test_transfer_steps_cannot_be_taken_twice(): void
    {
        $this->boxes('warehouse', $this->warehouseId, 2);
        $svc = app(TransferService::class);

        $this->actingAs($this->seller);
        $t = $svc->createTransferRequest(['from_warehouse_id' => $this->warehouseId, 'to_shop_id' => $this->shop->id,
            'items' => [['product_id' => $this->productId, 'quantity' => 2]]]);

        $this->actingAs($this->whMgr);
        $stale = Transfer::find($t->id);                 // the other device, still showing "pending"
        $svc->approveTransfer(Transfer::find($t->id));
        $this->refused(fn () => $svc->approveTransfer($stale));

        $svc->packBoxesForProduct(Transfer::find($t->id), $this->productId, 2);
        $stale = Transfer::find($t->id);
        $svc->finishPacking(Transfer::find($t->id));
        $this->refused(fn () => $svc->finishPacking($stale));

        $stale = Transfer::find($t->id);
        $svc->dispatch(Transfer::find($t->id), null);
        $this->refused(fn () => $svc->dispatch($stale, null));

        $this->actingAs($this->seller);
        $received = TransferBoxIds::of($t->id);
        $stale = Transfer::find($t->id);
        $svc->receiveTransfer(Transfer::find($t->id), $received);
        $this->refused(fn () => $svc->receiveTransfer($stale, $received));

        $this->assertSame(20, (int) $t->items()->value('quantity_received'), 'counted once');
    }

    public function test_a_register_cannot_be_closed_twice(): void
    {
        $svc   = app(DailySessionService::class);
        $stale = DailySession::find($this->day->id);
        $data  = ['actual_cash_counted' => 0, 'cash_to_owner_momo' => 0];

        $this->actingAs($this->seller);
        $svc->closeSession(DailySession::find($this->day->id), $data, $this->seller);
        $this->refused(fn () => $svc->closeSession($stale, $data, $this->seller));
    }

    public function test_an_expense_request_is_paid_only_once(): void
    {
        if (! DB::table('expense_categories')->where('name', 'Warehouse Support')->exists()) {
            DB::table('expense_categories')->insert(['name' => 'Warehouse Support', 'created_at' => now(), 'updated_at' => now()]);
        }
        $request = ExpenseRequest::create([
            'reference_number' => 'EXR' . uniqid(), 'requested_by' => $this->whMgr->id, 'warehouse_id' => $this->warehouseId,
            'target_shop_id' => $this->shop->id, 'amount' => 5000, 'reason' => 'Transport', 'status' => 'pending',
        ]);
        $stale = ExpenseRequest::find($request->id);
        $svc   = app(ExpenseRequestService::class);

        $this->actingAs($this->seller);
        $svc->approveAndPay(ExpenseRequest::find($request->id), $this->seller);
        $this->refused(fn () => $svc->approveAndPay($stale, $this->seller));

        $this->assertSame(1, DB::table('expenses')->where('expense_request_id', $request->id)->count());
    }

    public function test_a_customer_return_is_approved_only_once(): void
    {
        $return = ReturnModel::create([
            'return_number' => 'R' . substr(uniqid(), -9), 'shop_id' => $this->shop->id, 'reason' => ReturnReason::cases()[0],
            'refund_amount' => 3000, 'processed_by' => $this->seller->id, 'processed_at' => now(),
        ]);
        $stale = ReturnModel::find($return->id);

        $this->actingAs($this->owner);
        app(ReturnService::class)->approveReturn(ReturnModel::find($return->id), $this->owner);
        $this->refused(fn () => app(ReturnService::class)->approveReturn($stale, $this->owner));
    }

    public function test_a_held_sale_completed_on_one_device_cannot_be_sold_again_on_another(): void
    {
        $this->boxes('shop', $this->shop->id, 3);
        $held = HeldSale::create([
            'seller_id' => $this->seller->id, 'shop_id' => $this->shop->id, 'hold_reference' => 'HOLD-' . uniqid(),
            'cart_data' => [[
                'product_id' => $this->productId, 'product_name' => 'Shoe', 'source' => 'shop', 'source_id' => $this->shop->id,
                'mode' => 'box', 'unit_size' => 1, 'unit_name' => null, 'items_per_box' => 10, 'qty' => 1, 'price' => 28000,
                'line_total' => 28000, 'price_modified' => false, 'price_modification_reason' => null, 'is_full_box' => true,
                'quantity' => 1, 'original_price' => 28000, 'requires_owner_approval' => false,
            ]], 'cart_total' => 28000, 'item_count' => 1, 'needs_price_approval' => false,
        ]);

        $customer = DB::table('customers')->insertGetId(['name' => 'Buyer', 'registered_by' => $this->seller->id, 'phone' => '07' . random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now()]);

        $pos = Livewire::actingAs($this->seller)->test(UnifiedPos::class)
            ->call('resumeHeldSale', $held->id)
            ->set('selectedCustomerId', $customer);
        $held->delete();                                   // the other device finished it

        $before = Sale::count();
        $pos->call('completeSale')->assertSet('cart', [])->assertSet('resumingFromHeld', null);

        $this->assertSame($before, Sale::count(), 'nothing sold');
        $this->assertSame(3, Box::where('product_id', $this->productId)->where('status', 'full')->count());
    }
}

/** What the shop scans in: every box on the transfer, undamaged. */
class TransferBoxIds
{
    public static function of(int $transferId): array
    {
        return DB::table('transfer_boxes')->where('transfer_id', $transferId)->pluck('box_id')
            ->map(fn ($id) => ['box_id' => (int) $id, 'is_damaged' => false, 'damage_notes' => null])->all();
    }
}
