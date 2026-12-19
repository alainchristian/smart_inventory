<?php

namespace Tests\Feature\Returns;

use App\Livewire\Shop\Returns\ProcessReturn;
use App\Livewire\Shop\Returns\ReturnList;
use App\Enums\BoxStatus;
use App\Models\ActivityLog;
use App\Models\Box;
use App\Models\DailySession;
use App\Models\Product;
use App\Models\ReturnModel;
use App\Models\Sale;
use App\Models\User;
use App\Services\DayClose\DailySessionService;
use App\Services\Returns\ReturnService;
use App\Services\Sales\SaleService;
use App\Services\SettingsService;
use App\Support\ActivityPresenter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Customer returns: the server prices and checks everything, big returns are held
 * for the owner, and returned goods always find a home.
 * Runs on smart_inventory_test only (phpunit.xml + TestCase guard).
 */
class ReturnFlowTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private int $warehouseId;
    private User $seller;
    private User $owner;
    private int $cat;
    private Product $plates;   // 24 per box, 500 a piece, 11,000 a box, Dozen = 5,000
    private Product $cups;     // same prices

    protected function setUp(): void
    {
        parent::setUp();
        $u   = uniqid();
        $now = now()->toDateTimeString();

        $this->warehouseId = DB::table('warehouses')->insertGetId(['name' => "WH $u", 'code' => 'W' . substr($u, -8), 'created_at' => $now, 'updated_at' => $now]);
        $this->shopId = DB::table('shops')->insertGetId([
            'name' => "Shop $u", 'code' => 'S' . substr($u, -8), 'is_active' => true,
            'default_warehouse_id' => $this->warehouseId, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->seller = User::forceCreate([
            'name' => 'Seller', 'email' => "rs$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId,
        ]);
        $this->owner = User::forceCreate([
            'name' => 'Owner', 'email' => "ro$u@example.test", 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'owner',
        ]);
        DailySession::forceCreate([
            'shop_id' => $this->shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 0, 'opened_by' => $this->seller->id, 'opened_at' => now(),
        ]);

        $this->cat = DB::table('categories')->insertGetId(['name' => "Kitchen $u", 'code' => 'KI' . substr($u, -7), 'created_at' => $now, 'updated_at' => $now]);
        $s = app(SettingsService::class);
        $s->set('allow_individual_item_sales', true);
        $s->set('individual_sale_category_ids', [$this->cat]);
        $s->set('price_override_threshold', 20);
        $s->set('allow_seller_returns', true);
        $s->set('return_approval_threshold', 100000);
        $s->set('max_return_days', 30);

        $this->plates = $this->product('Plate', $u);
        $this->plates->sellUnits()->create(['name' => 'Dozen', 'size' => 12, 'price' => 5000]);
        $this->cups = $this->product('Cup', $u);
    }

    private function product(string $name, string $u): Product
    {
        return Product::forceCreate([
            'sku' => strtoupper(substr($name, 0, 2)) . $u, 'name' => "$name $u", 'items_per_box' => 24, 'category_id' => $this->cat,
            'purchase_price' => 300, 'selling_price' => 500, 'box_selling_price' => 11000, 'is_active' => true,
            'low_stock_threshold' => 10, 'reorder_point' => 20,
        ]);
    }

    private function box(Product $p, int $remaining): int
    {
        return DB::table('boxes')->insertGetId([
            'product_id' => $p->id, 'box_code' => 'B' . uniqid(), 'items_total' => 24, 'items_remaining' => $remaining,
            'status' => $remaining >= 24 ? 'full' : 'partial', 'location_type' => 'shop', 'location_id' => $this->shopId,
            'received_by' => $this->seller->id, 'received_at' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sell(array $line, string $pay = 'cash'): Sale
    {
        $this->actingAs($this->seller);

        return (new SaleService())->createMixedSale([
            'shop_id'  => $this->shopId,
            'payments' => [['method' => $pay, 'amount' => $line['qty'] * $line['price'], 'reference' => null]],
            'items'    => [$line + [
                'product_id' => $this->plates->id, 'source' => 'shop', 'source_id' => $this->shopId,
                'mode' => 'item', 'items_per_box' => 24, 'price_modified' => false,
            ]],
        ]);
    }

    private function sellDozen(): Sale
    {
        $this->box($this->plates, 24);
        return $this->sell(['qty' => 1, 'unit_size' => 12, 'price' => 5000]);
    }

    private function ret(Sale $sale, array $line = [], array $extra = [], ?User $by = null): ReturnModel
    {
        $item = $sale->items()->firstOrFail();

        return app(ReturnService::class)->processReturn($extra + [
            'shop_id' => $this->shopId, 'sale_id' => $sale->id, 'reason' => 'customer_request', 'refund_method' => 'cash',
            'items'   => [$line + ['original_sale_item_id' => $item->id, 'mode' => 'item', 'qty' => 12, 'qty_damaged' => 0]],
        ], $by ?? $this->seller);
    }

    private function stock(Product $p): int
    {
        return (int) Box::where('product_id', $p->id)->where('location_type', 'shop')->where('location_id', $this->shopId)
            ->whereIn('status', ['full', 'partial'])->sum('items_remaining');
    }

    // ── The server decides the money ────────────────────────────────────

    public function test_a_forged_price_in_the_browser_does_not_change_the_refund(): void
    {
        $sale = $this->sellDozen();
        $line = $sale->items()->first();

        $c = Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'back')->call('savePick', ProcessReturn::groupKey($line), 0, 12, 0, '')
            ->set('picks.' . ProcessReturn::groupKey($line) . '.pieces', 999)
            ->set('picks.' . ProcessReturn::groupKey($line) . '.price', 99999999)
            ->set('refundMethod', 'cash')
            ->call('chooseRemedy', 'money')->call('submitReturn');

        $return = ReturnModel::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame(5000, $return->refund_amount, 'the refund is the real price of the dozen');
        $this->assertNotNull($return->approved_at);
    }

    public function test_the_same_goods_cannot_be_refunded_twice(): void
    {
        $sale = $this->sellDozen();
        $this->ret($sale);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('already been returned in full');
        $this->ret($sale);
    }

    public function test_two_part_returns_add_up_to_exactly_the_line_price(): void
    {
        $sale = $this->sellDozen();
        $a = $this->ret($sale, ['qty' => 5]);
        $b = $this->ret($sale, ['qty' => 7]);

        $this->assertSame(2083, $a->refund_amount);
        $this->assertSame(2917, $b->refund_amount);
        $this->assertSame(5000, $a->refund_amount + $b->refund_amount);

        $this->expectException(\DomainException::class);
        $this->ret($sale, ['qty' => 1]);
    }

    public function test_a_line_that_is_not_on_the_sale_is_refused(): void
    {
        $sale  = $this->sellDozen();
        $other = $this->sell(['qty' => 1, 'unit_size' => 12, 'price' => 5000]);

        $this->expectException(\DomainException::class);
        app(ReturnService::class)->processReturn([
            'shop_id' => $this->shopId, 'sale_id' => $sale->id, 'reason' => 'defective', 'refund_method' => 'cash',
            'items' => [['original_sale_item_id' => $other->items()->first()->id, 'mode' => 'item', 'qty' => 1, 'qty_damaged' => 0]],
        ], $this->seller);
    }

    public function test_another_shop_cannot_return_this_sale(): void
    {
        $sale = $this->sellDozen();
        $now = now()->toDateTimeString();
        $otherShop = DB::table('shops')->insertGetId(['name' => 'Other ' . uniqid(), 'code' => 'O' . substr(uniqid(), -8), 'is_active' => true,
            'default_warehouse_id' => $this->warehouseId, 'created_at' => $now, 'updated_at' => $now]);

        $this->expectException(\DomainException::class);
        $this->ret($sale, [], ['shop_id' => $otherShop]);
    }

    public function test_return_numbers_are_unique_and_use_the_business_date(): void
    {
        $sale = $this->sellDozen();
        $a = $this->ret($sale, ['qty' => 6]);
        $b = $this->ret($sale, ['qty' => 6]);

        $this->assertNotSame($a->return_number, $b->return_number);
        $this->assertStringStartsWith('RET-' . business_today()->format('Ymd') . '-', $a->return_number);
    }

    /** "Back in stock" for every good piece of a return (the decision on the Damaged Goods page). */
    private function backInStock(ReturnModel $r, ?User $by = null): void
    {
        foreach ($this->records($r)->where('condition', 'good')->where('disposition', 'pending')->get() as $rec) {
            app(\App\Services\Inventory\DamagedRecoveryService::class)->recover($rec, (int) $rec->quantity_damaged, $by ?? $this->owner);
        }
    }

    // ── Returned goods wait for a decision (owner or that shop) ─────────

    private function goodRecord(ReturnModel $r): \App\Models\DamagedGood
    {
        return $this->records($r)->where('condition', 'good')->firstOrFail();
    }

    /** The waiting records a return fed (one record may hold several returns of a product). */
    private function records(ReturnModel $r)
    {
        return \App\Models\DamagedGood::where('source_type', 'return')->whereIn('id',
            DB::table('damaged_good_sources')->where('source_type', 'return')->where('source_id', $r->id)->pluck('damaged_good_id'));
    }

    public function test_returned_pieces_wait_and_the_shop_puts_some_back_in_stock(): void
    {
        $sale = $this->sellDozen();
        $before = $this->stock($this->plates);
        $rec = $this->goodRecord($this->ret($sale));

        $this->assertTrue($rec->isPending());
        $this->assertSame(12, (int) $rec->quantity_damaged);
        $this->assertSame($before, $this->stock($this->plates), 'nothing back on sale yet');

        app(\App\Services\Inventory\DamagedRecoveryService::class)->recover($rec, 5, $this->seller);

        $this->assertSame($before + 5, $this->stock($this->plates));
        $rec->refresh();
        $this->assertSame(7, (int) $rec->quantity_damaged, '7 still to decide');
        $this->assertTrue($rec->isPending());
        $this->assertSame(1, \App\Models\Alert::where('title', 'Returned Goods Decided')->where('entity_id', $rec->id)->where('user_id', $this->owner->id)->count(), 'the owner is told');
    }

    public function test_the_shop_dismisses_or_sells_returned_pieces_as_is_and_the_sale_is_final(): void
    {
        $sale = $this->sellDozen();
        $rec = $this->goodRecord($this->ret($sale));

        $page = Livewire::actingAs($this->seller)->test(\App\Livewire\Shop\DamagedGoods\DamagedGoodsList::class)
            ->call('openDispositionModal', $rec->id)
            ->set('dispositionDecision', 'discount_sale')->set('clearancePrice', 300)->set('clearanceQty', 12)
            ->call('saveDisposition')->assertHasNoErrors();
        $rec->refresh();
        $this->assertSame(\App\Enums\DispositionType::DISCOUNT_SALE, $rec->disposition);
        $this->assertSame(12, (int) $rec->clearance_qty_left);

        // sold at the till as clearance: a final sale
        $this->actingAs($this->seller);
        $sold = (new SaleService())->createMixedSale([
            'shop_id' => $this->shopId, 'payments' => [['method' => 'cash', 'amount' => 600, 'reference' => null]],
            'items' => [['product_id' => $this->plates->id, 'source' => 'shop', 'source_id' => $this->shopId, 'mode' => 'clearance',
                'damaged_good_id' => $rec->id, 'qty' => 2, 'price' => 300, 'items_per_box' => 24, 'price_modified' => false]],
        ]);
        $this->assertTrue($sold->items()->first()->isSpecialSale());

        // another record: dismissed
        $rec2 = $this->goodRecord($this->ret($this->sellDozen()));
        Livewire::actingAs($this->seller)->test(\App\Livewire\Shop\DamagedGoods\DamagedGoodsList::class)
            ->call('openDispositionModal', $rec2->id)->set('dispositionDecision', 'write_off')->call('saveDisposition');
        $this->assertSame(\App\Enums\DispositionType::WRITE_OFF, $rec2->fresh()->disposition);
    }

    public function test_only_the_owner_or_that_shop_decides_returned_goods(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));
        $otherShop = DB::table('shops')->insertGetId(['name' => 'Other ' . uniqid(), 'code' => 'O' . substr(uniqid(), -7), 'created_at' => now(), 'updated_at' => now()]);
        $other = User::forceCreate([
            'name' => 'Other seller', 'email' => 'os' . uniqid() . '@example.test', 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $otherShop,
        ]);

        $d = app(\App\Services\Inventory\DamageDecisions::class);
        $this->assertTrue($d->canDecide($this->seller, $rec));
        $this->assertTrue($d->canDecide($this->owner, $rec));
        $this->assertFalse($d->canDecide($other, $rec));

        try {
            $d->assertCanDecide($this->seller, $rec, 'return_to_supplier');
            $this->fail('a shop may only restock, sell as is or dismiss');
        } catch (\DomainException) {
        }

        // damage recorded by hand is that shop's call too
        $manual = \App\Models\DamagedGood::create([
            'damage_reference' => 'DG-T-' . uniqid(), 'source_type' => 'manual', 'product_id' => $this->plates->id, 'quantity_damaged' => 1,
            'location_type' => 'shop', 'location_id' => $this->shopId, 'disposition' => 'pending', 'damage_description' => 'x',
            'estimated_loss' => 500, 'recorded_by' => $this->owner->id, 'recorded_at' => now(),
        ]);
        $this->assertTrue($d->canDecide($this->seller, $manual));
        $this->assertFalse($d->canDecide($other, $manual));
    }

    public function test_the_wrong_item_list_holds_only_this_shops_own_products(): void
    {
        $sale = $this->sellDozen();
        $soldOut = $this->product('Ladle', uniqid());
        $this->box($soldOut, 24);
        DB::table('boxes')->where('product_id', $soldOut->id)->update(['items_remaining' => 0, 'status' => 'empty']);
        $never = $this->product('Kettle', uniqid());
        $this->box($this->cups, 24);
        $otherCategory = DB::table('categories')->insertGetId(['name' => 'Other ' . uniqid(), 'code' => 'OC' . substr(uniqid(), -7), 'created_at' => now(), 'updated_at' => now()]);
        $notSold = $this->product('Boot', uniqid());
        $notSold->update(['category_id' => $otherCategory]);
        $this->box($notSold, 24);
        DB::table('shops')->where('id', $this->shopId)->update(['sells_all_categories' => false]);
        DB::table('shop_categories')->insert(['shop_id' => $this->shopId, 'category_id' => $this->cat]);

        $c = Livewire::actingAs($this->seller)->test(ProcessReturn::class)->call('selectSale', $sale->id);
        $names = fn () => $c->instance()->actualResults->pluck('name')->all();

        $listed = $names();
        $this->assertContains($this->cups->name, $listed);
        $this->assertNotContains($soldOut->name, $listed);     // only when searched for
        $this->assertNotContains($never->name, $listed);
        $this->assertNotContains($notSold->name, $listed);     // a category this shop doesn't sell

        $c->set('actualSearch', 'Ladle');
        $this->assertContains($soldOut->name, $names());
        $c->set('actualSearch', 'Boot');
        $this->assertSame([], $names());
    }

    // ── Stock always finds a home ───────────────────────────────────────

    public function test_returned_pieces_go_back_into_the_box_they_came_from(): void
    {
        $boxId = $this->box($this->plates, 24);
        $sale  = $this->sell(['qty' => 1, 'unit_size' => 12, 'price' => 5000]);   // takes 12 from that box
        $this->assertSame(12, $this->stock($this->plates));

        $r = $this->ret($sale);
        $this->assertSame(12, $this->stock($this->plates), 'returned pieces wait for a decision');
        $this->backInStock($r);

        $this->assertSame(24, $this->stock($this->plates));
        $this->assertSame(24, Box::find($boxId)->items_remaining);
        $this->assertSame('full', Box::find($boxId)->status->value);
    }

    public function test_a_whole_box_comes_back_as_a_sealed_box_even_when_the_box_was_emptied(): void
    {
        $boxId = $this->box($this->plates, 24);
        $sale  = $this->sell(['qty' => 1, 'mode' => 'box', 'price' => 11000]);
        $this->assertSame('empty', Box::find($boxId)->status->value);

        $this->backInStock($this->ret($sale, ['mode' => 'box', 'qty' => 1]));

        $this->assertSame('full', Box::find($boxId)->fresh()->status->value);
        $this->assertSame(24, $this->stock($this->plates));
        $this->assertSame(1, Box::where('product_id', $this->plates->id)->count(), 'no extra box was invented');
    }

    public function test_stock_is_never_lost_when_the_original_box_has_left_the_shop(): void
    {
        $boxId = $this->box($this->plates, 24);
        $sale  = $this->sell(['qty' => 1, 'unit_size' => 12, 'price' => 5000]);
        Box::whereKey($boxId)->update(['location_type' => 'warehouse', 'location_id' => $this->warehouseId]);

        $this->backInStock($this->ret($sale));

        $this->assertSame(12, $this->stock($this->plates), 'the 12 pieces are countable at the shop again');
        $this->assertSame(1, Box::where('box_code', 'like', 'RTN-%')->where('product_id', $this->plates->id)->count());
    }

    public function test_damaged_pieces_do_not_go_back_to_stock(): void
    {
        $sale = $this->sellDozen();
        $r = $this->ret($sale, ['qty_damaged' => 4]);
        $this->backInStock($r);

        $this->assertSame(24 - 4, $this->stock($this->plates));
        $this->assertSame(4, (int) DB::table('damaged_goods')->where('source_type', 'return')->where('source_id', $r->id)->sum('quantity_damaged'));
    }

    // ── Held returns ────────────────────────────────────────────────────

    private function holdEverything(): void
    {
        app(SettingsService::class)->set('return_approval_threshold', 1000);
    }

    public function test_a_big_return_is_held_nothing_moves_until_the_owner_approves(): void
    {
        $this->holdEverything();
        $sale  = $this->sellDozen();
        $after = $this->stock($this->plates);

        $r = $this->ret($sale);

        $this->assertNull($r->approved_at);
        $this->assertNull($r->effects_applied_at);
        $this->assertSame(0, $r->refund_amount);
        $this->assertSame(5000, $r->requested_refund);
        $this->assertSame($after, $this->stock($this->plates), 'stock has not moved');
        $session = DailySession::where('shop_id', $this->shopId)->firstOrFail();
        $this->assertSame(0, app(DailySessionService::class)->computeLiveSummary($session)['total_refunds_cash'], 'the drawer has not paid anything');

        // the owner is told, once
        $this->assertSame(1, \App\Models\Alert::where('entity_type', 'return')->where('entity_id', $r->id)->where('user_id', $this->owner->id)->count());

        app(ReturnService::class)->approveReturn($r, $this->owner);

        $r->refresh();
        $this->assertSame(5000, $r->refund_amount);
        $this->assertNotNull($r->effects_applied_at);
        $this->backInStock($r);
        $this->assertSame($after + 12, $this->stock($this->plates));
        $this->assertSame(5000, app(DailySessionService::class)->computeLiveSummary($session)['total_refunds_cash']);
        $this->assertSame(0, \App\Models\Alert::where('entity_type', 'return')->where('entity_id', $r->id)->where('is_resolved', false)
            ->where('title', 'Return Needs Your Approval')->count(), 'the approval alert is resolved');
    }

    public function test_the_shop_processes_a_held_return_itself_once_the_limit_is_raised(): void
    {
        $this->holdEverything();
        $r = $this->ret($this->sellDozen());

        try {
            app(ReturnService::class)->proceedHeld($r, $this->seller);
            $this->fail('still above the limit');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('still needs the owner', $e->getMessage());
        }

        app(SettingsService::class)->set('return_approval_threshold', 100000);
        Livewire::actingAs($this->seller)->test(\App\Livewire\Shop\Returns\ReturnList::class)
            ->assertSee('Process now')
            ->call('proceedHeld', $r->id);

        $r->refresh();
        $this->assertNotNull($r->approved_at);
        $this->assertSame($this->seller->id, (int) $r->approved_by);
        $this->assertSame(5000, $r->refund_amount);
    }

    public function test_approving_twice_does_not_restock_twice(): void
    {
        $this->holdEverything();
        $r = $this->ret($this->sellDozen());
        app(ReturnService::class)->approveReturn($r, $this->owner);
        $stock = $this->stock($this->plates);

        try {
            app(ReturnService::class)->approveReturn(ReturnModel::find($r->id), $this->owner);
        } catch (\Exception) {
        }

        $this->assertSame($stock, $this->stock($this->plates));
    }

    public function test_rejecting_a_held_return_changes_nothing_and_frees_the_goods(): void
    {
        $this->holdEverything();
        $sale = $this->sellDozen();
        $stock = $this->stock($this->plates);
        $r = $this->ret($sale);

        app(ReturnService::class)->rejectReturn($r, $this->owner, 'Customer wore them');

        $this->assertNotNull(ReturnModel::withTrashed()->find($r->id)->rejected_at);
        $this->assertNull(ReturnModel::find($r->id), 'a rejected return is out of every list and report');
        $this->assertSame($stock, $this->stock($this->plates));
        $this->assertSame('Customer wore them', ReturnModel::withTrashed()->find($r->id)->rejection_reason);
        $this->assertSame(1, \App\Models\Alert::where('entity_type', 'return')->where('entity_id', $r->id)->where('user_id', $this->seller->id)->where('title', 'Return Rejected')->count());

        // the goods can be returned again (this time within the limit)
        app(SettingsService::class)->set('return_approval_threshold', 100000);
        $again = $this->ret($sale);
        $this->assertSame(5000, $again->refund_amount);
    }

    public function test_only_the_owner_can_reject_and_a_reason_is_needed(): void
    {
        $this->holdEverything();
        $r = $this->ret($this->sellDozen());

        try {
            app(ReturnService::class)->rejectReturn($r, $this->seller, 'no');
            $this->fail('seller rejected');
        } catch (\DomainException) {
        }
        $this->expectException(\DomainException::class);
        app(ReturnService::class)->rejectReturn($r, $this->owner, ' ');
    }

    public function test_a_return_already_processed_cannot_be_rejected(): void
    {
        $r = $this->ret($this->sellDozen());   // auto-approved
        $this->expectException(\DomainException::class);
        app(ReturnService::class)->rejectReturn($r, $this->owner, 'too late');
    }

    public function test_a_cash_refund_needs_an_open_register_when_the_owner_approves(): void
    {
        $this->holdEverything();
        $r = $this->ret($this->sellDozen());
        DailySession::where('shop_id', $this->shopId)->update(['status' => 'closed']);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('register is not open');
        app(ReturnService::class)->approveReturn($r, $this->owner);
    }

    public function test_refunding_by_a_method_the_customer_did_not_pay_with_waits_for_the_owner(): void
    {
        $sale = $this->sellDozen();   // paid cash
        $r = $this->ret($sale, [], ['refund_method' => 'mobile_money']);

        $this->assertNull($r->approved_at);
        $this->assertStringContainsString('differs from how the sale was paid', $r->approval_reason);
    }

    public function test_when_managers_may_not_self_approve_every_return_waits(): void
    {
        app(SettingsService::class)->set('allow_seller_returns', false);
        $r = $this->ret($this->sellDozen());

        $this->assertNull($r->approved_at);
        $this->assertSame(0, $r->refund_amount);
    }

    // ── Exchanges ───────────────────────────────────────────────────────

    private function exchange(Sale $sale, ?int $replacementId, int $qty = 2): ReturnModel
    {
        return $this->ret($sale, ['qty' => $qty, 'replacement_product_id' => $replacementId], ['is_exchange' => true, 'refund_method' => null]);
    }

    public function test_an_exchange_hands_out_the_replacement_from_shop_stock(): void
    {
        $this->box($this->plates, 24);
        $this->box($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);               // 2 single plates, 1,000
        $this->assertSame(22, $this->stock($this->plates));

        $r = $this->exchange($sale, $this->cups->id);
        $this->backInStock($r);

        $this->assertSame(0, $r->refund_amount);
        $this->assertSame(24, $this->stock($this->plates), 'the plates are back');
        $this->assertSame(22, $this->stock($this->cups), 'two cups left with the customer');
        $this->assertNotNull($r->items()->first()->replacement_box_id);
    }

    public function test_an_exchange_that_opens_a_sealed_box_leaves_a_short_box_with_its_reason(): void
    {
        $this->box($this->plates, 24);
        $cupBox = $this->box($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);

        $r = $this->exchange($sale, $this->cups->id);

        $box = Box::find($cupBox);
        $this->assertSame(22, (int) $box->items_remaining);
        $this->assertStringContainsString($r->return_number, (string) $box->short_reason);
        $this->assertTrue(app(\App\Services\Sales\ShortBoxService::class)->isShort($box));
    }

    public function test_an_exchange_for_something_worth_a_different_amount_is_refused(): void
    {
        $this->box($this->plates, 24);
        $this->box($this->cups, 24);
        $this->cups->update(['selling_price' => 700]);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('must be the same value');
        $this->exchange($sale, $this->cups->id);
    }

    public function test_an_exchange_without_a_replacement_or_without_stock_is_refused_and_leaves_no_trace(): void
    {
        $this->box($this->plates, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);
        $before = ReturnModel::withTrashed()->count();

        try {
            $this->exchange($sale, null);
            $this->fail('no replacement chosen');
        } catch (\DomainException) {
        }

        $this->holdEverything();   // held first, then the stock check happens on approval
        app(SettingsService::class)->set('return_approval_threshold', 0);
        $held = $this->exchange($sale, $this->cups->id);          // cups have no stock
        $this->assertNull($held->approved_at);
        try {
            app(ReturnService::class)->approveReturn($held, $this->owner);
            $this->fail('no stock to give');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('only has 0', $e->getMessage());
        }

        $this->assertNull(ReturnModel::find($held->id)->approved_at, 'a failed approval changes nothing');
        $this->assertSame(22, $this->stock($this->plates), 'the plates were not restocked either');
        $this->assertSame($before + 1, ReturnModel::withTrashed()->count());
    }

    // ── Exchange replacement from the warehouse ─────────────────────────

    private function warehouseBox(Product $p, int $remaining, ?int $warehouseId = null): int
    {
        return DB::table('boxes')->insertGetId([
            'product_id' => $p->id, 'box_code' => 'W' . uniqid(), 'items_total' => (int) $p->items_per_box, 'items_remaining' => $remaining,
            'status' => $remaining >= (int) $p->items_per_box ? 'full' : 'partial', 'location_type' => 'warehouse',
            'location_id' => $warehouseId ?? $this->warehouseId,
            'received_by' => $this->seller->id, 'received_at' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function warehouseStock(Product $p): int
    {
        return (int) Box::where('product_id', $p->id)->where('location_type', 'warehouse')->where('location_id', $this->warehouseId)
            ->whereIn('status', ['full', 'partial'])->sum('items_remaining');
    }

    private function warehouseManager(?int $warehouseId = null): User
    {
        return User::forceCreate([
            'name' => 'WH Manager', 'email' => 'wm' . uniqid() . '@example.test', 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'warehouse_manager', 'location_type' => 'warehouse', 'location_id' => $warehouseId ?? $this->warehouseId,
        ]);
    }

    private function exchangeFromWarehouse(Sale $sale, array $extra = [], int $qty = 2): ReturnModel
    {
        return $this->ret($sale, ['qty' => $qty, 'replacement_product_id' => $this->cups->id], $extra + [
            'is_exchange' => true, 'refund_method' => null,
            'replacement_source' => 'warehouse', 'fulfillment_method' => 'pickup',
        ]);
    }

    public function test_an_exchange_from_the_warehouse_takes_its_stock_and_waits_for_the_hand_over(): void
    {
        $this->box($this->plates, 24);
        $this->box($this->cups, 24);
        $this->warehouseBox($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);

        $r = $this->exchangeFromWarehouse($sale);
        $this->backInStock($r);

        $this->assertSame('warehouse', $r->replacement_source);
        $this->assertSame($this->warehouseId, (int) $r->replacement_warehouse_id);
        $this->assertSame('pending', $r->fulfillment_status);
        $this->assertSame(12, strlen($r->fulfillment_pickup_code));
        $this->assertSame(24, $this->stock($this->plates), 'the plates are back at the shop');
        $this->assertSame(24, $this->stock($this->cups), "the shop's cups are untouched");
        $this->assertSame(22, $this->warehouseStock($this->cups), 'two cups leave the warehouse');

        // Another warehouse can't hand it over; this one can
        $otherWh = DB::table('warehouses')->insertGetId(['name' => 'Other WH', 'code' => 'OW' . substr(uniqid(), -7), 'created_at' => now(), 'updated_at' => now()]);
        try {
            app(ReturnService::class)->handOverReplacement($r, $this->warehouseManager($otherWh), 'Jean', 'data:image/png;base64,x');
            $this->fail('another warehouse');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Only this warehouse', $e->getMessage());
        }

        $wm = $this->warehouseManager();
        $this->actingAs($wm)->get(route('warehouse.sales.fulfillment.exchange-picking-slip', $r->id))
            ->assertOk()->assertSee('Pick note')->assertSee($r->return_number)->assertSee('2 items');
        app(ReturnService::class)->handOverReplacement($r, $wm, 'Jean', 'data:image/png;base64,x');
        $r->refresh();
        $this->assertSame('fulfilled', $r->fulfillment_status);
        $this->assertSame('Jean', $r->fulfillment_recipient_name);
        $this->assertSame($wm->id, (int) $r->fulfillment_confirmed_by);
        $this->assertTrue(ActivityLog::where('action', 'exchange_handed_over')->where('entity_id', $r->id)->exists());

        $this->expectException(\DomainException::class);
        app(ReturnService::class)->handOverReplacement($r, $wm, 'Jean', 'data:image/png;base64,x');   // only once
    }

    public function test_a_held_exchange_from_the_warehouse_takes_nothing_until_approved(): void
    {
        $this->box($this->plates, 24);
        $this->warehouseBox($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);
        $this->holdEverything();
        app(SettingsService::class)->set('return_approval_threshold', 0);

        $r = $this->exchangeFromWarehouse($sale);
        $this->assertNull($r->fulfillment_status, 'not in the queue while held');
        $this->assertSame(24, $this->warehouseStock($this->cups));

        app(ReturnService::class)->approveReturn($r, $this->owner);
        $this->assertSame('pending', $r->fresh()->fulfillment_status);
        $this->assertSame(22, $this->warehouseStock($this->cups));
    }

    public function test_a_transporter_is_needed_for_delivery_and_the_warehouse_must_have_the_stock(): void
    {
        $this->box($this->plates, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);

        try {
            $this->exchangeFromWarehouse($sale, ['fulfillment_method' => 'transporter']);
            $this->fail('no transporter');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('transporter', $e->getMessage());
        }

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The warehouse only has 0');
        $this->exchangeFromWarehouse($sale);   // the warehouse has no cups
    }

    public function test_a_box_exchanged_for_a_product_packed_differently_gives_that_products_boxes(): void
    {
        // Cups packed 12 to a box at the same box price: 1 box of 24 plates = 1 box of 12 cups
        $this->cups->update(['items_per_box' => 12, 'selling_price' => 917]);
        $this->box($this->plates, 24);
        $loose = $this->warehouseBox($this->cups, 5);
        $sealed = $this->warehouseBox($this->cups, 12);
        $sale = $this->sell(['mode' => 'box', 'qty' => 1, 'price' => 11000]);

        $r = $this->ret($sale, ['mode' => 'box', 'qty' => 1, 'replacement_product_id' => $this->cups->id], [
            'is_exchange' => true, 'refund_method' => null, 'replacement_source' => 'warehouse', 'fulfillment_method' => 'pickup',
        ]);

        $item = $r->items()->first();
        $this->assertSame(12, $item->replacement_quantity, '12 cups, not 24');
        $this->assertSame(1, $item->replacement_boxes);
        $this->assertSame(0, (int) Box::find($sealed)->items_remaining, 'a whole sealed box goes');
        $this->assertSame(5, (int) Box::find($loose)->items_remaining, 'the opened box is left alone');
    }

    public function test_the_fulfillment_queue_lists_and_hands_over_an_exchange(): void
    {
        app(SettingsService::class)->set('fulfillment_require_signature', false);
        $this->box($this->plates, 24);
        $this->warehouseBox($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);
        $r = $this->exchangeFromWarehouse($sale);
        $wm = $this->warehouseManager();

        Livewire::actingAs($wm)->test(\App\Livewire\Warehouse\Sales\FulfillmentQueue::class)
            ->assertSee($r->return_number)
            ->call('requestExchangeHandover', $r->id)
            ->set('exchangeRecipient', 'Aline')
            ->call('handOverExchange')->assertHasNoErrors()
            ->assertSet('confirmingExchangeId', null);

        $this->assertSame('fulfilled', $r->fresh()->fulfillment_status);

        // Scanning its code (scan-mode warehouses) finds it, already handed over
        app(SettingsService::class)->set('fulfillment_dispatch_method', 'scan');
        Livewire::actingAs($wm)->test(\App\Livewire\Warehouse\Sales\FulfillmentQueue::class)
            ->set('receiptCode', $r->fulfillment_pickup_code)->call('scanReceipt')
            ->assertSee('Already handed to Aline');
    }

    public function test_a_waiting_exchange_can_switch_to_a_transporter_keeping_its_code(): void
    {
        $this->box($this->plates, 24);
        $this->warehouseBox($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);
        $r = $this->exchangeFromWarehouse($sale);
        $code = $r->fulfillment_pickup_code;
        $t = DB::table('transporters')->insertGetId(['name' => 'Moto ' . uniqid(), 'phone' => '0788000000', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        Livewire::actingAs($this->seller)->test(ReturnList::class)
            ->call('openHandover', $r->id, 'change')
            ->set('hoMethod', 'transporter')->set('hoTransporterId', (string) $t)
            ->call('saveHandover')->assertHasNoErrors()->assertSet('handoverId', null);

        $r->refresh();
        $this->assertSame('transporter', $r->fulfillment_method);
        $this->assertSame($t, (int) $r->fulfillment_transporter_id);
        $this->assertSame($code, $r->fulfillment_pickup_code);
        $this->assertSame('pending', $r->fulfillment_status);
    }

    public function test_a_waiting_exchange_can_be_given_at_the_shop_instead(): void
    {
        $this->box($this->plates, 24);
        $this->box($this->cups, 24);
        $whBox = $this->warehouseBox($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);
        $r = $this->exchangeFromWarehouse($sale);
        $this->assertSame(22, $this->warehouseStock($this->cups));

        try {
            app(ReturnService::class)->moveReplacementToShop($r, $this->seller, '');
            $this->fail('a reason is needed');
        } catch (\DomainException) {
        }
        try {
            app(ReturnService::class)->moveReplacementToShop($r, $this->warehouseManager(), 'Came back to the shop');
            $this->fail('the warehouse may not move it to the shop');
        } catch (\DomainException) {
        }

        app(ReturnService::class)->moveReplacementToShop($r, $this->seller, 'Came back to the shop');

        $r->refresh();
        $this->assertSame('shop', $r->replacement_source);
        $this->assertNull($r->fulfillment_status);
        $this->assertNull($r->fulfillment_pickup_code);
        $this->assertSame(24, $this->warehouseStock($this->cups), 'the warehouse has its cups back');
        $this->assertSame(24, (int) Box::find($whBox)->items_remaining, 'in the box they came from');
        $this->assertSame(22, $this->stock($this->cups), 'two cups left the shop instead');
        $this->assertTrue(ActivityLog::where('action', 'exchange_moved_to_shop')->where('entity_id', $r->id)->exists());
    }

    public function test_giving_it_at_the_shop_changes_nothing_when_the_shop_has_no_stock(): void
    {
        $this->box($this->plates, 24);
        $this->warehouseBox($this->cups, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);
        $r = $this->exchangeFromWarehouse($sale);

        try {
            app(ReturnService::class)->moveReplacementToShop($r, $this->seller, 'Came back to the shop');
            $this->fail('the shop has no cups');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('The shop only has 0', $e->getMessage());
        }
        $this->assertSame('pending', $r->fresh()->fulfillment_status);
        $this->assertSame(22, $this->warehouseStock($this->cups));
    }

    public function test_the_queue_says_rejected_and_counts_exchanges_in_its_cards(): void
    {
        app(SettingsService::class)->set('fulfillment_dispatch_method', 'scan');
        $this->box($this->plates, 24);
        $this->warehouseBox($this->cups, 48);
        $sale = $this->sell(['qty' => 4, 'price' => 500]);
        $waiting = $this->exchangeFromWarehouse($sale);

        $this->holdEverything();
        app(SettingsService::class)->set('return_approval_threshold', 0);
        $rejected = $this->exchangeFromWarehouse($sale);
        app(ReturnService::class)->rejectReturn($rejected, $this->owner, 'Not our goods');

        $queue = Livewire::actingAs($this->warehouseManager())->test(\App\Livewire\Warehouse\Sales\FulfillmentQueue::class);
        $stats = $queue->instance()->getStatsProperty();
        $this->assertSame(1, $stats['pending_exchanges']);
        $this->assertGreaterThanOrEqual(1, $stats['pending']);
        $this->assertSame(2, $stats['pending_items'], 'the two cups to pick');

        $queue->set('receiptCode', $rejected->fulfillment_pickup_code)->call('scanReceipt')
            ->assertSee('This return was rejected');
        $this->assertSame('pending', $waiting->fulfillment_status);
    }

    public function test_a_same_product_exchange_uses_the_opened_box_it_was_sold_from(): void
    {
        $soldFrom = $this->box($this->plates, 10);              // opened: the sale takes from it
        $sealed   = $this->box($this->plates, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);
        $this->assertSame(8, (int) Box::find($soldFrom)->items_remaining);

        $older = $this->box($this->plates, 15);                 // another opened box, older still
        DB::table('boxes')->where('id', $older)->update(['received_at' => '2025-12-01']);

        // 2 plates come back damaged, 2 plates go out in their place
        $this->ret($sale, ['qty' => 2, 'pieces_damaged' => 2, 'condition_notes' => 'Chipped', 'replacement_product_id' => $this->plates->id],
            ['is_exchange' => true, 'refund_method' => null]);

        $this->assertSame(6, (int) Box::find($soldFrom)->items_remaining, 'taken from the box they were sold from');
        $this->assertSame(15, (int) Box::find($older)->items_remaining);
        $this->assertSame(24, (int) Box::find($sealed)->items_remaining, 'no sealed box opened');
    }

    public function test_an_exchange_opens_a_sealed_box_only_for_what_opened_boxes_cannot_give(): void
    {
        $opened = $this->box($this->plates, 3);
        $sealed = $this->box($this->plates, 24);
        $sale = $this->sell(['qty' => 2, 'price' => 500]);      // opened box: 1 left

        $this->ret($sale, ['qty' => 2, 'pieces_damaged' => 2, 'condition_notes' => 'Chipped', 'replacement_product_id' => $this->plates->id],
            ['is_exchange' => true, 'refund_method' => null]);

        $this->assertSame(0, (int) Box::find($opened)->items_remaining, 'the opened box is used up first');
        $this->assertSame(23, (int) Box::find($sealed)->items_remaining, 'only the 1 missing piece from the sealed box');
    }

    // ── Box-only products: loose pieces come from opened boxes only ─────

    /** Shoes: a category sold by full box only, 12 a box, 60,000 a box → 5,000 a piece. */
    private function boxOnlyShoes(): Product
    {
        $u = uniqid();
        $cat = DB::table('categories')->insertGetId(['name' => "Shoes $u", 'code' => 'SH' . substr($u, -7), 'created_at' => now(), 'updated_at' => now()]);

        return Product::forceCreate([
            'sku' => 'SH' . $u, 'name' => "Shoe $u", 'items_per_box' => 12, 'category_id' => $cat,
            'purchase_price' => 3000, 'selling_price' => 5000, 'box_selling_price' => 60000, 'is_active' => true,
            'low_stock_threshold' => 1, 'reorder_point' => 2,
        ]);
    }

    private function shoeBox(Product $p, int $remaining, string $where = 'shop'): int
    {
        return DB::table('boxes')->insertGetId([
            'product_id' => $p->id, 'box_code' => 'S' . uniqid(), 'items_total' => 12, 'items_remaining' => $remaining,
            'status' => $remaining >= 12 ? 'full' : 'partial', 'location_type' => $where,
            'location_id' => $where === 'shop' ? $this->shopId : $this->warehouseId,
            'received_by' => $this->seller->id, 'received_at' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** 3 shoes sold out of a loose box, then exchanged for 3 of the same shoe. */
    private function exchangeLooseShoes(Product $shoe, int $looseBoxId, array $extra = []): ReturnModel
    {
        $this->actingAs($this->seller);
        $sale = (new SaleService())->createMixedSale([
            'shop_id'  => $this->shopId,
            'payments' => [['method' => 'cash', 'amount' => 15000, 'reference' => null]],
            'items'    => [['product_id' => $shoe->id, 'source' => 'shop', 'source_id' => $this->shopId, 'mode' => 'loose_box',
                'box_id' => $looseBoxId, 'qty' => 3, 'price' => 5000, 'items_per_box' => 12, 'price_modified' => false]],
        ]);

        return $this->ret($sale, ['qty' => 3, 'pieces_damaged' => 3, 'condition_notes' => 'Torn', 'replacement_product_id' => $shoe->id],
            $extra + ['is_exchange' => true, 'refund_method' => null]);
    }

    public function test_a_box_only_product_replaces_loose_pieces_from_an_opened_box(): void
    {
        $shoe = $this->boxOnlyShoes();
        $loose = $this->shoeBox($shoe, 8);
        $sealed = $this->shoeBox($shoe, 12);

        $r = $this->exchangeLooseShoes($shoe, $loose);

        $this->assertNotNull($r->approved_at);
        $this->assertSame(2, (int) Box::find($loose)->items_remaining, '8 − 3 sold − 3 replacement');
        $this->assertSame(12, (int) Box::find($sealed)->items_remaining, 'the sealed box stays sealed');
    }

    public function test_with_no_opened_box_left_an_exchange_opens_a_sealed_one_which_becomes_a_loose_box(): void
    {
        $shoe = $this->boxOnlyShoes();
        $loose = $this->shoeBox($shoe, 3);   // sold out by the sale itself
        $sealed = $this->shoeBox($shoe, 12);
        $other = $this->shoeBox($shoe, 12);

        $this->exchangeLooseShoes($shoe, $loose);

        $opened = Box::find($sealed);
        $this->assertSame(9, (int) $opened->items_remaining);
        $this->assertSame(BoxStatus::PARTIAL, $opened->status);
        $this->assertNotNull($opened->short_reason);
        $this->assertTrue(app(\App\Services\Sales\LooseBoxService::class)->isLooseBox($opened), 'sold by the piece from Loose boxes');
        $this->assertSame(12, (int) Box::find($other)->items_remaining, 'only one box opened');
    }

    public function test_a_box_only_replacement_can_come_from_an_opened_box_at_the_warehouse(): void
    {
        $shoe = $this->boxOnlyShoes();
        $loose = $this->shoeBox($shoe, 3);
        $whLoose = $this->shoeBox($shoe, 5, 'warehouse');
        $whSealed = $this->shoeBox($shoe, 12, 'warehouse');

        $r = $this->exchangeLooseShoes($shoe, $loose, ['replacement_source' => 'warehouse', 'fulfillment_method' => 'pickup']);

        $this->assertSame('pending', $r->fulfillment_status);
        $this->assertSame(2, (int) Box::find($whLoose)->items_remaining);
        $this->assertSame(12, (int) Box::find($whSealed)->items_remaining);
    }

    // ── Wrong item in the box ───────────────────────────────────────────

    /** A box of 24 plates was bought; 4 of the pieces turned out to be cups. */
    private function boughtBoxOfPlates(): Sale
    {
        $this->box($this->plates, 24);

        return $this->sell(['qty' => 1, 'mode' => 'box', 'price' => 11000]);
    }

    private function swapWrong(Sale $sale, int $pieces = 4, array $extra = [], array $line = []): ReturnModel
    {
        return $this->ret($sale, $line + ['qty' => $pieces, 'actual_product_id' => $this->cups->id],
            $extra + ['is_wrong_item' => true, 'is_exchange' => true, 'refund_method' => null]);
    }

    public function test_wrong_items_in_a_box_are_swapped_for_what_was_bought_with_no_money(): void
    {
        $sale = $this->boughtBoxOfPlates();
        $this->box($this->plates, 24);                       // the right ones come from here
        $this->box($this->cups, 20);                         // the cups' own box, 4 short

        $r = $this->swapWrong($sale);

        $this->assertTrue($r->is_wrong_item);
        $this->assertSame('wrong_item', $r->reason->value);
        $this->assertSame(0, $r->refund_amount);
        $this->assertSame(20, $this->stock($this->plates), '4 right plates left with the customer');
        $item = $r->items()->firstOrFail();
        $this->assertSame($this->cups->id, $item->product_id, 'what physically came back');
        $this->assertSame($this->plates->id, $item->replacement_product_id);

        $this->backInStock($r);
        $this->assertSame(24, $this->stock($this->cups), 'the cups go back into their own opened box');

        // The customer still holds the full box, so all of it can still be returned
        $line = $sale->items()->firstOrFail();
        $this->assertSame(0, app(ReturnService::class)->alreadyReturned([$line->id])[$line->id]['pieces']);
        $full = $this->ret($sale, ['mode' => 'box', 'qty' => 1]);
        $this->assertSame(11000, $full->refund_amount);
    }

    public function test_pieces_swapped_out_of_a_mixed_box_leave_stock_alone(): void
    {
        $sale = $this->boughtBoxOfPlates();
        $this->box($this->cups, 24);

        $r = $this->swapWrong($sale, 4, ['replacement_source' => 'mixed_box']);

        $this->assertSame(0, $this->stock($this->plates));
        $this->assertSame(24, $this->stock($this->cups));
        $this->assertSame(0, $this->records($r)->count(), 'nothing waits under Returned Items');
    }

    public function test_the_same_pieces_cannot_be_swapped_twice_and_it_must_be_another_product(): void
    {
        $sale = $this->boughtBoxOfPlates();
        $this->swapWrong($sale, 20, ['replacement_source' => 'mixed_box']);

        foreach ([[5, []], [1, ['actual_product_id' => $this->plates->id]]] as [$qty, $line]) {
            try {
                $this->swapWrong($sale, $qty, ['replacement_source' => 'mixed_box'], $line);
                $this->fail('should have been refused');
            } catch (\DomainException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(1, ReturnModel::where('sale_id', $sale->id)->count());
    }

    public function test_a_wrong_item_swap_can_come_from_the_warehouse(): void
    {
        $sale = $this->boughtBoxOfPlates();
        $this->warehouseBox($this->plates, 24);

        $r = $this->swapWrong($sale, 4, ['replacement_source' => 'warehouse', 'fulfillment_method' => 'pickup']);

        $this->assertSame('pending', $r->fulfillment_status);
        $this->assertSame(20, $this->warehouseStock($this->plates));
    }

    public function test_the_wizard_records_a_wrong_item_swap(): void
    {
        $this->box($this->cups, 24);   // a product this shop has
        $elsewhere = $this->product('Cupboard', uniqid());   // never at this shop
        $sale = $this->boughtBoxOfPlates();
        $this->box($this->plates, 24);
        $line = $sale->items()->with('product')->firstOrFail();
        $key  = ProcessReturn::groupKey($line);

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->assertSee('What happened?')->assertSee('Wrong item in the box')
            ->call('chooseProblem', 'wrong_item')->assertSet('reason', 'wrong_item')
            ->call('nextStep')->assertSet('currentStep', 3)->assertSee('Which items are wrong?')
            ->call('savePick', $key, 0, 4, 0, '')->assertSee('What was in the box instead?')
            ->call('goToStep', 4)->assertSet('currentStep', 3)          // which product was it?
            ->call('chooseActual', $key, $this->plates->id)->assertSet("picks.$key.actual_product_id", null)
            ->set('actualSearch', 'Cup')->assertSee($this->cups->name)->assertDontSee($elsewhere->name)
            ->call('chooseActual', $key, $this->cups->id)
            ->call('goToStep', 6)->assertSet('currentStep', 4)          // money or goods?
            ->assertSee('Refund')->assertSee('Exchange')
            ->call('chooseRemedy', 'goods')->assertSee('Found in a mixed box')
            ->call('goToStep', 6)->assertSet('currentStep', 6)->assertSee($this->cups->name)->assertSee('What to do')
            ->call('submitReturn')->assertRedirect(route('shop.returns.index'));

        $this->assertTrue(ReturnModel::where('sale_id', $sale->id)->firstOrFail()->is_wrong_item);
        $this->assertSame(20, $this->stock($this->plates));

        Livewire::actingAs($this->seller)->test(ReturnList::class)->assertSee('Wrong item');
    }

    // ── Exchanged goods that are thrown away are a loss ─────────────────

    private function lossNow(): array
    {
        \Illuminate\Support\Facades\Cache::flush();
        $day = business_today()->toDateString();

        return app(\App\Services\Analytics\LossAnalyticsService::class)->getLossKpis($day, $day, "shop:{$this->shopId}");
    }

    private function dismiss(ReturnModel $r): void
    {
        $rec = $this->goodRecord($r);
        app(\App\Services\Inventory\DamagedDecisionService::class)->decide($rec, ['write_off' => (int) $rec->quantity_damaged], $this->owner);
    }

    public function test_dismissing_exchanged_goods_counts_as_a_loss_and_refunded_ones_do_not(): void
    {
        $this->box($this->plates, 24);
        $this->box($this->cups, 24);
        $sale = $this->sell(['qty' => 4, 'price' => 500]);
        $exchange = $this->ret($sale, ['qty' => 2, 'replacement_product_id' => $this->cups->id], ['is_exchange' => true, 'refund_method' => null]);
        $this->assertSame(0, $this->lossNow()['damaged_loss'], 'good pieces still waiting are not lost');

        $refund = $this->ret($sale, ['qty' => 2]);                  // same waiting record: 1,000 refunded
        $this->dismiss($exchange);

        $loss = $this->lossNow();
        $this->assertSame(1000, $loss['damaged_loss'], 'the exchanged half only');
        $this->assertSame(1000, $loss['total_refunds']);
        $this->assertSame(2000, $loss['total_loss']);
    }

    public function test_a_wrong_item_can_be_refunded_instead(): void
    {
        $sale = $this->boughtBoxOfPlates();
        $this->box($this->plates, 24);

        $r = $this->swapWrong($sale, 4, ['is_exchange' => false, 'refund_method' => 'cash'], []);
        if ($r->isHeld()) {
            app(ReturnService::class)->approveReturn($r, $this->owner);
        }

        $r->refresh();
        $this->assertSame((int) round(11000 * 4 / 24), (int) $r->refund_amount);
        $this->assertSame('Wrong item', $r->typeLabel());
        $this->assertSame(24, $this->stock($this->plates), 'nothing was handed over');
        $this->assertSame($this->cups->id, (int) $r->items()->first()->product_id, 'what came back');
        $line = $sale->items()->firstOrFail();
        $this->assertSame(4, app(ReturnService::class)->alreadyReturned([$line->id])[$line->id]['pieces'], 'paid back, so used up');
        $this->assertSame(4, (int) $this->records($r)->sum('quantity_damaged'), 'the wrong pieces wait for a decision');
    }

    // ── Short box ───────────────────────────────────────────────────────

    private function short(Sale $sale, int $pieces = 2, array $extra = [], ?User $by = null): ReturnModel
    {
        return $this->ret($sale, ['qty' => $pieces], $extra + ['is_short' => true, 'is_exchange' => true, 'refund_method' => null], $by);
    }

    public function test_a_shop_manager_gives_the_missing_pieces_of_a_short_box(): void
    {
        $sale = $this->boughtBoxOfPlates();
        $this->box($this->plates, 24);

        $r = $this->short($sale);
        $this->assertNotNull($r->approved_at, 'no owner approval needed');
        $this->assertSame(22, $this->stock($this->plates));
        $this->assertSame(0, $this->records($r)->count(), 'nothing came back');
        $this->assertSame(0, (int) $r->refund_amount);
        $this->assertSame('Short box', $r->typeLabel());
        $this->assertGreaterThan(0, $this->lossNow()['short_loss']);
        $line = $sale->items()->firstOrFail();
        $this->assertSame(0, app(ReturnService::class)->alreadyReturned([$line->id])[$line->id]['pieces'], 'they hold the full box now');
    }

    public function test_a_short_box_can_be_refunded_and_those_pieces_cannot_be_returned_too(): void
    {
        $sale = $this->boughtBoxOfPlates();

        $r = $this->short($sale, 2, ['is_exchange' => false, 'refund_method' => 'cash'], $this->owner);

        $this->assertSame((int) round(11000 * 2 / 24), (int) $r->refund_amount);
        $this->assertSame(0, $this->stock($this->plates));
        $line = $sale->items()->firstOrFail();
        $this->assertSame(2, app(ReturnService::class)->alreadyReturned([$line->id])[$line->id]['pieces']);
        $this->assertSame(0, $this->records($r)->count());
    }

    public function test_pieces_found_here_leave_stock_alone_and_bad_short_claims_are_refused(): void
    {
        $sale = $this->boughtBoxOfPlates();

        $this->short($sale, 20, ['replacement_source' => 'mixed_box'], $this->owner);
        $this->assertSame(0, $this->lossNow()['short_loss']);

        foreach ([5, 24] as $pieces) {      // only 4 are left to claim; a whole box is not "short"
            try {
                $this->short($sale, $pieces, ['replacement_source' => 'mixed_box'], $this->owner);
                $this->fail('should have been refused');
            } catch (\DomainException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_the_wizard_records_a_short_box(): void
    {
        $sale = $this->boughtBoxOfPlates();
        $this->box($this->plates, 24);
        $key = ProcessReturn::groupKey($sale->items()->with('product')->firstOrFail());

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'short')->assertSet('reason', 'short_box')
            ->call('nextStep')->assertSee('How many pieces are missing?')
            ->call('savePick', $key, 1, 2, 2, 'x')                       // only the missing pieces count
            ->assertSet("picks.$key.boxes", 0)->assertSet("picks.$key.pieces", 2)->assertSet("picks.$key.damaged", 0)
            ->call('nextStep')->assertSee('Refund')->assertSee('Exchange')
            ->call('chooseRemedy', 'money')->assertSee('How is the money paid back?')
            ->call('chooseRemedy', 'goods')->assertSee('Found here')
            ->call('goToStep', 6)->assertSet('currentStep', 6)->assertSee('Nothing comes back from the customer.')
            ->call('submitReturn')->assertRedirect(route('shop.returns.index'));

        $this->assertTrue(ReturnModel::where('sale_id', $sale->id)->firstOrFail()->is_short);
    }

    // ── Screens, audit ──────────────────────────────────────────────────

    public function test_the_owner_sees_and_rejects_held_returns_in_the_list(): void
    {
        $this->holdEverything();
        $r = $this->ret($this->sellDozen());

        Livewire::actingAs($this->owner)->test(ReturnList::class)
            ->assertSee($r->return_number)->assertSee('not paid yet')
            ->call('openReject', $r->id)->assertSet('rejectingId', $r->id)
            ->call('confirmReject')->assertHasErrors('rejectReason')
            ->set('rejectReason', 'Not our product')->call('confirmReject')->assertHasNoErrors()
            ->assertSet('rejectingId', null)
            ->set('statusFilter', 'rejected')->assertSee($r->return_number)->assertSee('Not our product');
    }

    public function test_a_shop_manager_cannot_reject_or_approve_in_the_list(): void
    {
        $this->holdEverything();
        $r = $this->ret($this->sellDozen());

        Livewire::actingAs($this->seller)->test(ReturnList::class)->call('openReject', $r->id)->assertForbidden();
    }

    public function test_the_return_form_warns_when_the_owner_will_have_to_approve(): void
    {
        $this->holdEverything();
        $sale = $this->sellDozen();
        $line = $sale->items()->first();

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'back')->call('savePick', ProcessReturn::groupKey($line), 0, 12, 0, '')
            ->call('goToStep', 4)->call('chooseRemedy', 'money')
            ->assertSee('the owner must approve');
    }

    public function test_the_form_does_not_offer_a_line_that_was_already_returned(): void
    {
        $sale = $this->sellDozen();
        $this->ret($sale);
        $line = $sale->items()->first();

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'back')->call('nextStep')->call('savePick', ProcessReturn::groupKey($line), 0, 1, 0, '')
            ->assertSet('picks', [])->assertSee('already returned in full');
    }

    public function test_the_audit_entry_names_the_method_amount_and_whether_it_was_held(): void
    {
        $r = $this->ret($this->sellDozen());
        $log = ActivityLog::where('action', 'processed')->where('entity_id', $r->id)->firstOrFail();

        $this->assertSame('returns', $log->module);
        $this->assertSame('cash', $log->details['refund_method']);
        $this->assertNull($log->details['held_for_owner']);
        $this->assertSame(5000, $log->new_values['refund_amount']);
        $this->assertStringContainsString('refunding 5,000 RWF by Cash', (new ActivityPresenter())->summary($log));
        $this->assertNotNull($log->location_name);

        $this->holdEverything();
        $held = $this->ret($this->sell(['qty' => 1, 'unit_size' => 12, 'price' => 5000]));
        $this->assertNotNull(ActivityLog::where('action', 'processed')->where('entity_id', $held->id)->firstOrFail()->details['held_for_owner']);

        app(ReturnService::class)->rejectReturn($held, $this->owner, 'Not allowed');
        $rej = ActivityLog::where('action', 'rejected')->where('entity_id', $held->id)->firstOrFail();
        $this->assertStringContainsString('rejected return', (new ActivityPresenter())->summary($rej));
    }

    // ── One row per product; boxes, loose pieces and damaged pieces ─────

    private function sellTwoBoxes(): Sale
    {
        $this->box($this->plates, 24);
        $this->box($this->plates, 24);

        return $this->sell(['mode' => 'box', 'qty' => 2, 'price' => 11000]);
    }

    public function test_boxes_of_one_product_on_a_sale_are_one_row(): void
    {
        $sale = $this->sellTwoBoxes();
        $this->assertCount(2, $sale->items, 'the sale keeps one line per box');

        $groups = Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->instance()->groupsFor($sale->fresh('items.product'));

        $this->assertCount(1, $groups);
        $g = array_values($groups)[0];
        $this->assertSame(2, $g['left_boxes']);
        $this->assertSame(48, $g['left_pieces']);
        $this->assertStringContainsString('2 boxes', $g['sold_label']);
    }

    public function test_a_whole_box_and_loose_pieces_of_the_other_box_come_back_with_damage_in_pieces(): void
    {
        $sale = $this->sellTwoBoxes();
        $key  = ProcessReturn::groupKey($sale->items->first());

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'back')
            ->call('savePick', $key, 1, 3, 2, 'Two plates cracked')
            ->assertSet("picks.$key.boxes", 1)->assertSet("picks.$key.pieces", 3)->assertSet("picks.$key.damaged", 2)
            ->set('refundMethod', 'cash')->set('reason', 'damaged')
            ->call('chooseRemedy', 'money')->call('submitReturn');

        $r = ReturnModel::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame(11000 + 1375, $r->refund_amount, 'one box + 3/24 of the other; damaged pieces are refunded in full');
        $this->assertSame(27, (int) $r->items()->sum('quantity_returned'));
        $this->assertSame(2, (int) $r->items()->sum('quantity_damaged'));
        $this->backInStock($r);
        $this->assertSame(25, $this->stock($this->plates), '27 back, 2 of them damaged');
        $this->assertSame(2, (int) \App\Models\DamagedGood::where('source_type', 'return')->where('source_id', $r->id)->sum('quantity_damaged'));
    }

    public function test_a_box_returned_with_broken_pieces_goes_back_opened_and_short(): void
    {
        $sale = $this->sellTwoBoxes();
        $line = $sale->items->first();

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'back')
            ->call('savePick', ProcessReturn::groupKey($line), 1, 0, 2, 'Broken in transport')
            ->set('refundMethod', 'cash')->call('chooseRemedy', 'money')->call('submitReturn');

        $r = ReturnModel::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame(11000, $r->refund_amount);
        $this->backInStock($r);
        $box = Box::find($line->box_id);
        $this->assertSame('partial', $box->status->value);
        $this->assertSame(22, (int) $box->items_remaining);
        $this->assertStringContainsString('2 damaged pieces', (string) $box->short_reason);
    }

    public function test_damage_needs_a_description_and_the_pick_is_kept_inside_what_was_sold(): void
    {
        $sale = $this->sellTwoBoxes();
        $key  = ProcessReturn::groupKey($sale->items->first());

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)
            ->call('savePick', $key, 1, 0, 3, '')->assertSet('picks', [])
            ->call('savePick', $key, 9, 99, 999, 'all broken')
            ->assertSet("picks.$key.boxes", 2)->assertSet("picks.$key.pieces", 0)->assertSet("picks.$key.damaged", 48);
    }

    public function test_the_wizard_stops_at_the_first_step_that_is_not_done(): void
    {
        $sale = $this->sellDozen();
        $key  = ProcessReturn::groupKey($sale->items()->first());

        $c = Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('goToStep', 6)->assertSet('currentStep', 1)
            ->call('selectSale', $sale->id)->assertSet('currentStep', 2)
            ->call('goToStep', 6)->assertSet('currentStep', 2)          // what happened?
            ->call('chooseProblem', 'back')
            ->call('goToStep', 6)->assertSet('currentStep', 3)          // nothing chosen yet
            ->call('savePick', $key, 0, 2, 0, '')
            ->call('nextStep')->assertSet('currentStep', 4)
            ->call('goToStep', 6)->assertSet('currentStep', 4)          // money or goods?
            ->call('chooseRemedy', 'goods')->call('goToStep', 6)->assertSet('currentStep', 4);   // no replacement chosen

        $c->call('chooseRemedy', 'money')->call('goToStep', 6)->assertSet('currentStep', 6)
            ->assertSee('Check and confirm')->call('previousStep')->assertSet('currentStep', 5);
    }

    public function test_the_replacement_picker_counts_boxes_and_the_pieces_in_opened_ones(): void
    {
        $this->box($this->cups, 24);
        $this->box($this->cups, 24);
        $this->box($this->cups, 7);
        $this->box($this->cups, 15);
        $sale = $this->sellDozen();
        $key  = ProcessReturn::groupKey($sale->items()->first());

        $c = Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'back')->call('savePick', $key, 0, 2, 0, '')
            ->call('goToStep', 4)->assertSet('currentStep', 4)->call('chooseRemedy', 'goods');

        $cups = collect($c->instance()->replacementOptions)->firstWhere('id', $this->cups->id);
        $this->assertSame(2, $cups['sealed']);
        $this->assertSame([15, 7], $cups['opened']);
        $c->assertSeeText('2 sealed boxes')->assertSeeText('24 pcs each')->assertSeeText('15 pcs');

        $c->call('chooseReplacement', $key, 999999)->assertSet("picks.$key.replacement_product_id", null)
            ->call('chooseReplacement', $key, $this->cups->id)->assertSet("picks.$key.replacement_product_id", $this->cups->id)
            ->call('goToStep', 6)->assertSet('currentStep', 6)->assertSeeText('Hand-over')->assertSeeText($this->cups->name);
    }

    // ── Returned items: one record per product, put back into opened boxes first ──

    public function test_returns_of_one_product_add_up_into_one_waiting_record(): void
    {
        $a = $this->ret($this->sellDozen());
        $b = $this->ret($this->sellDozen(), ['qty' => 5]);
        $c = $this->ret($this->sellDozen(), ['qty' => 4, 'pieces_damaged' => 4, 'condition_notes' => 'Chipped']);

        $good = $this->goodRecord($a);
        $this->assertSame($good->id, $this->goodRecord($b)->id, 'same product, shop and condition: one record');
        $this->assertSame(17, (int) $good->quantity_damaged);
        $this->assertSame(2, DB::table('damaged_good_sources')->where('damaged_good_id', $good->id)->count(), 'every return is kept as a source');
        $this->assertSame((int) DB::table('damaged_good_sources')->where('damaged_good_id', $good->id)->sum('value'), (int) $good->estimated_loss);

        $damaged = $this->records($c)->where('condition', 'damaged')->firstOrFail();
        $this->assertNotSame($good->id, $damaged->id, 'damaged pieces are their own record');
        $this->assertSame(4, (int) $damaged->quantity_damaged);
    }

    public function test_back_in_stock_fills_the_opened_box_first_until_it_is_full(): void
    {
        $sale = $this->sellDozen();                       // the sold box now holds 12
        $opened = (int) $sale->items()->first()->box_id;
        $other  = $this->box($this->plates, 20);          // another opened box, 20 of 24
        DB::table('boxes')->where('id', $other)->update(['loose_piece_price' => 450, 'short_reason' => 'Opened for exchange']);
        $before = DB::table('boxes')->where('product_id', $this->plates->id)->count();

        $rec = $this->goodRecord($this->ret($sale));
        app(\App\Services\Inventory\DamagedRecoveryService::class)->recover($rec, 12, $this->seller);

        $o = Box::find($other);
        $this->assertSame(BoxStatus::FULL, $o->status, 'the fullest opened box is filled first and becomes a full box');
        $this->assertSame(24, (int) $o->items_remaining);
        $this->assertNull($o->loose_piece_price, 'a full box is sold as a box again');
        $this->assertNull($o->short_reason);
        $this->assertSame(20, (int) Box::find($opened)->items_remaining, 'the other 8 pieces fill the next opened box');
        $this->assertSame($before, DB::table('boxes')->where('product_id', $this->plates->id)->count(), 'no new box');
    }

    public function test_one_step_decision_split_across_outcomes(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));
        $stock = $this->stock($this->plates);
        $value = (int) $rec->estimated_loss;

        app(\App\Services\Inventory\DamagedDecisionService::class)
            ->decide($rec, ['recover' => 5, 'discount_sale' => 4, 'write_off' => 2], $this->seller, 300, 'Inspected');

        $this->assertSame($stock + 5, $this->stock($this->plates));
        $rec->refresh();
        $this->assertTrue($rec->isPending(), '1 piece still waiting');
        $this->assertSame(1, (int) $rec->quantity_damaged);

        $parts = \App\Models\DamagedGood::where('split_from_id', $rec->id)->get()->keyBy(fn ($d) => $d->disposition->value);
        $this->assertSame(4, (int) $parts['discount_sale']->quantity_damaged);
        $this->assertSame(4, (int) $parts['discount_sale']->clearance_qty_left);
        $this->assertSame(300, (int) $parts['discount_sale']->clearance_price);
        $this->assertSame(2, (int) $parts['write_off']->quantity_damaged);
        $this->assertSame($value, (int) $rec->estimated_loss + (int) $rec->loss_recovered + $parts->sum('estimated_loss'), 'value is split, never lost');
        $this->assertSame(1, \App\Models\Alert::where('title', 'Returned Goods Decided')->where('user_id', $this->owner->id)->count(), 'the owner is told once');
    }

    public function test_decisions_are_checked(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));
        $svc = app(\App\Services\Inventory\DamagedDecisionService::class);

        foreach ([
            [['recover' => 13], null, $this->seller],
            [['return_to_supplier' => 2], null, $this->seller],
            [['discount_sale' => 2], null, $this->seller],
            [[], null, $this->owner],
        ] as [$parts, $price, $by]) {
            try {
                $svc->decide($rec, $parts, $by, $price);
                $this->fail('should be refused: ' . json_encode($parts));
            } catch (\DomainException) {
            }
        }
        $this->assertSame(12, (int) $rec->fresh()->quantity_damaged);

        $svc->decide($rec, ['return_to_supplier' => 12], $this->owner);
        $this->assertSame(\App\Enums\DispositionType::RETURN_TO_SUPPLIER, $rec->fresh()->disposition, 'all of it: the record itself is decided');
    }

    public function test_the_returned_items_page_decides_in_one_step(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));

        Livewire::actingAs($this->seller)->test(\App\Livewire\Inventory\ReturnedItems::class)->set('tab', 'waiting')
            ->assertSee($this->plates->name)
            ->call('openDecide', $rec->id)
            ->assertSet('parts.recover', '12')
            ->set('parts.recover', '10')->set('parts.write_off', '2')
            ->call('saveDecision')->assertHasNoErrors()->assertSet('decidingId', null);

        $rec->refresh();
        $this->assertSame(\App\Enums\DispositionType::WRITE_OFF, $rec->disposition);
        $this->assertSame(10, (int) $rec->pieces_recovered);

        Livewire::actingAs($this->seller)->test(\App\Livewire\Inventory\ReturnedItems::class)->set('tab', 'decided')
            ->assertSee('Dismissed');
    }

    public function test_a_shop_only_sees_its_own_returned_items(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));
        $otherShop = DB::table('shops')->insertGetId(['name' => 'Other ' . uniqid(), 'code' => 'O' . substr(uniqid(), -7), 'created_at' => now(), 'updated_at' => now()]);
        $other = User::forceCreate([
            'name' => 'Other seller', 'email' => 'os' . uniqid() . '@example.test', 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $otherShop,
        ]);

        Livewire::actingAs($other)->test(\App\Livewire\Inventory\ReturnedItems::class)->set('tab', 'waiting')
            ->set('shopFilter', (string) $this->shopId)
            ->assertDontSee($this->plates->name);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::actingAs($other)->test(\App\Livewire\Inventory\ReturnedItems::class)->call('openDecide', $rec->id);
    }

    public function test_damage_recorded_by_hand_adds_up_per_product_and_returns_leave_the_damaged_goods_page(): void
    {
        $this->goodRecord($this->ret($this->sellDozen()));
        $this->box($this->plates, 24);
        $page = fn () => Livewire::actingAs($this->owner)->test(\App\Livewire\Shop\DamagedGoods\DamagedGoodsList::class)
            ->set('recordLocationId', 'shop:' . $this->shopId)->set('recordProductId', $this->plates->id)
            ->set('recordQuantity', '3')->set('recordDescription', 'Dropped')
            ->call('saveRecord')->assertHasNoErrors();
        $page();
        $page();

        $manual = \App\Models\DamagedGood::where('source_type', 'manual')->where('product_id', $this->plates->id)->get();
        $this->assertCount(1, $manual);
        $this->assertSame(6, (int) $manual->first()->quantity_damaged);
        $this->assertSame(6 * (int) $this->plates->selling_price, (int) $manual->first()->estimated_loss);

        Livewire::actingAs($this->owner)->test(\App\Livewire\Shop\DamagedGoods\DamagedGoodsList::class)
            ->assertSee('for a decision')
            ->assertViewHas('damagedGoods', fn ($p) => collect($p->items())->every(fn ($d) => $d->source_type !== 'return'));
    }

    public function test_a_reminder_when_returned_items_wait_too_long(): void
    {
        app(SettingsService::class)->set('returned_items_alert_days', 3);
        $rec = $this->goodRecord($this->ret($this->sellDozen()));
        $alert = fn () => \App\Models\Alert::where('title', 'Returned Items Waiting')->where('entity_id', $this->shopId)->where('is_resolved', false);

        $this->artisan('alerts:generate');
        $this->assertSame(0, $alert()->count(), 'not yet');

        $rec->forceFill(['recorded_at' => now()->subDays(4)])->save();
        $this->artisan('alerts:generate');
        $this->artisan('alerts:generate');
        $this->assertSame(1, $alert()->count(), 'one reminder per shop');

        app(\App\Services\Inventory\DamagedDecisionService::class)->decide($rec, ['recover' => 12], $this->seller);
        $this->artisan('alerts:generate');
        $this->assertSame(0, $alert()->count(), 'resolved once decided');
    }

    // ── Send to the warehouse, repair, supplier claims, photos, merge ────

    public function test_returned_pieces_sent_to_the_warehouse_fill_its_opened_box_on_arrival(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));
        $whOpen = $this->warehouseBox($this->plates, 20);
        $whBoxes = Box::where('product_id', $this->plates->id)->where('location_type', 'warehouse')->count();
        $shopStock = $this->stock($this->plates);

        app(\App\Services\Inventory\DamagedDecisionService::class)->decide($rec, ['sent_to_warehouse' => 12], $this->seller);
        $rec->refresh();
        $this->assertSame(\App\Enums\DispositionType::SENT_TO_WAREHOUSE, $rec->disposition);
        $this->assertNotNull($rec->stock_return_id);
        $this->assertSame($shopStock, $this->stock($this->plates), 'never on sale at the shop');

        app(\App\Services\Inventory\StockReturnService::class)->receive($rec->stockReturn, [], null, $this->warehouseManager());

        $this->assertSame(24, (int) Box::find($whOpen)->items_remaining, 'the warehouse\'s opened box is filled first');
        $this->assertSame(BoxStatus::FULL, Box::find($whOpen)->status);
        $this->assertSame(20 + 12, $this->warehouseStock($this->plates));
        $this->assertSame($whBoxes + 1, Box::where('product_id', $this->plates->id)->where('location_type', 'warehouse')->count(),
            'only the carrier box is reused for the 8 pieces that did not fit: no extra box');
    }

    public function test_a_cancelled_send_puts_the_pieces_back_to_waiting(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));
        app(\App\Services\Inventory\DamagedDecisionService::class)->decide($rec, ['sent_to_warehouse' => 12], $this->seller);
        $rec->refresh();
        $stock = $this->stock($this->plates);

        app(\App\Services\Inventory\StockReturnService::class)->cancel($rec->stockReturn, 'Wrong', $this->seller);

        $rec->refresh();
        $this->assertTrue($rec->isPending());
        $this->assertNull($rec->stock_return_id);
        $this->assertSame($stock, $this->stock($this->plates), 'the carrier box never becomes stock');
    }

    public function test_damaged_pieces_cannot_go_to_the_warehouse(): void
    {
        $r = $this->ret($this->sellDozen(), ['pieces_damaged' => 12, 'condition_notes' => 'Broken']);
        $rec = $this->records($r)->where('condition', 'damaged')->firstOrFail();
        $this->expectException(\DomainException::class);
        app(\App\Services\Inventory\DamagedDecisionService::class)->decide($rec, ['sent_to_warehouse' => 12], $this->owner);
    }

    public function test_repair_comes_back_as_waiting_and_repaired(): void
    {
        $r = $this->ret($this->sellDozen(), ['pieces_damaged' => 12, 'condition_notes' => 'Broken']);
        $rec = $this->records($r)->where('condition', 'damaged')->firstOrFail();
        $svc = app(\App\Services\Inventory\DamagedDecisionService::class);
        $svc->decide($rec, ['repair' => 12], $this->owner);
        $this->assertTrue($rec->fresh()->isAtRepair());

        Livewire::actingAs($this->seller)->test(\App\Livewire\Inventory\ReturnedItems::class)->set('tab', 'follow')
            ->assertSee('At repair')
            ->call('openFollow', $rec->id)->set('followAmount', '2000')->call('saveFollow')->assertHasNoErrors();

        $rec->refresh();
        $this->assertTrue($rec->isPending());
        $this->assertSame('repaired', $rec->condition);
        $this->assertSame(2000, (int) $rec->repair_cost);

        $svc->decide($rec, ['recover' => 12], $this->seller);
        $this->assertSame(12, (int) $rec->fresh()->pieces_recovered);
    }

    public function test_supplier_claims_credit_or_replace(): void
    {
        $svc = app(\App\Services\Inventory\DamagedDecisionService::class);
        $r = $this->ret($this->sellDozen(), ['pieces_damaged' => 12, 'condition_notes' => 'Faulty']);
        $rec = $this->records($r)->where('condition', 'damaged')->firstOrFail();
        $loss = (int) $rec->estimated_loss;
        $svc->decide($rec, ['return_to_supplier' => 12], $this->owner, null, null, 'Acme');
        $rec->refresh();
        $this->assertTrue($rec->hasOpenClaim());
        $this->assertSame('Acme', $rec->supplier_name);

        try {
            $svc->settleClaim($rec, 'credited', $this->seller, 1000);
            $this->fail('only the owner settles');
        } catch (\DomainException) {
        }
        $svc->settleClaim($rec, 'credited', $this->owner, 1000);
        $rec->refresh();
        $this->assertSame('credited', $rec->claim_status);
        $this->assertSame($loss - 1000, (int) $rec->estimated_loss, 'the credit comes off the loss');

        $r2 = $this->ret($this->sellDozen(), ['pieces_damaged' => 12, 'condition_notes' => 'Faulty']);
        $rec2 = $this->records($r2)->where('condition', 'damaged')->firstOrFail();
        $svc->decide($rec2, ['return_to_supplier' => 12], $this->owner);
        $stock = $this->stock($this->plates);
        Livewire::actingAs($this->owner)->test(\App\Livewire\Inventory\ReturnedItems::class)
            ->call('openFollow', $rec2->id)->set('claimResult', 'replaced')->set('followPieces', '12')
            ->call('saveFollow')->assertHasNoErrors();
        $this->assertSame($stock + 12, $this->stock($this->plates), 'replaced pieces go into stock');
        $this->assertSame(0, (int) $rec2->fresh()->estimated_loss);
    }

    public function test_damage_photos_are_kept_with_the_returned_items(): void
    {
        $sale = $this->sellDozen();
        $rec  = $this->records($this->ret($sale, ['pieces_damaged' => 2, 'condition_notes' => 'Cracked']))->where('condition', 'damaged')->firstOrFail();
        $line = DB::table('damaged_good_sources')->where('damaged_good_id', $rec->id)->value('return_item_id');

        $id = app(\App\Services\Inventory\DamagePhotos::class)->store(
            \Illuminate\Http\UploadedFile::fake()->image('crack.jpg', 3000, 2000), $this->seller, $line);
        $row = DB::table('damage_photos')->find($id);
        $this->assertSame(1280, (int) $row->width, 'shrunk to 1280 px');
        $this->assertSame([$id], $rec->photoIds());

        $this->actingAs($this->seller)->get(route('damage-photos.show', $id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $stranger = User::forceCreate([
            'name' => 'Other', 'email' => 'x' . uniqid() . '@example.test', 'password' => 'x', 'is_active' => true, 'must_change_password' => false,
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => DB::table('shops')->insertGetId(['name' => 'S' . uniqid(), 'code' => 'Z' . substr(uniqid(), -7), 'created_at' => now(), 'updated_at' => now()]),
        ]);
        $this->actingAs($stranger)->get(route('damage-photos.show', $id))->assertNotFound();
    }

    public function test_existing_waiting_records_are_merged(): void
    {
        $a = $this->goodRecord($this->ret($this->sellDozen()));
        // An older record of the same product made before aggregation
        $b = $a->replicate(['damage_reference']);
        $b->damage_reference = 'RG-OLD-' . uniqid();
        $b->quantity_damaged = 3;
        $b->estimated_loss = 1251;
        $b->save();
        DB::table('damaged_good_sources')->insert(['damaged_good_id' => $b->id, 'source_type' => 'return', 'quantity' => 3, 'value' => 1251,
            'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $total = (int) $a->estimated_loss + 1251;

        $this->assertGreaterThanOrEqual(1, \App\Services\Inventory\DamagedGoodsLedger::mergeWaiting());

        $a->refresh();
        $this->assertSame(15, (int) $a->quantity_damaged);
        $this->assertSame($total, (int) $a->estimated_loss);
        $this->assertSoftDeleted('damaged_goods', ['id' => $b->id]);
        $this->assertSame(2, DB::table('damaged_good_sources')->where('damaged_good_id', $a->id)->count());
    }

    public function test_photos_uploaded_on_the_return_form_reach_the_returned_items(): void
    {
        $sale = $this->sellDozen();
        $key  = ProcessReturn::groupKey($sale->items()->first());

        Livewire::actingAs($this->seller)->test(ProcessReturn::class)
            ->call('selectSale', $sale->id)->call('chooseProblem', 'back')
            ->call('savePick', $key, 0, 4, 2, 'Cracked rims')
            ->set("photos.$key", [\Illuminate\Http\UploadedFile::fake()->image('a.jpg', 800, 600)])
            ->assertHasNoErrors()
            ->set('refundMethod', 'cash')->set('reason', 'damaged')
            ->call('chooseRemedy', 'money')->call('submitReturn');

        $r   = ReturnModel::where('sale_id', $sale->id)->latest('id')->firstOrFail();
        $rec = $this->records($r)->where('condition', 'damaged')->firstOrFail();
        $this->assertCount(1, $rec->photoIds());
    }

    public function test_the_decision_sheet_starts_with_every_piece_on_the_leftover_option(): void
    {
        $rec = $this->goodRecord($this->ret($this->sellDozen()));

        Livewire::actingAs($this->seller)->test(\App\Livewire\Inventory\ReturnedItems::class)
            ->call('openDecide', $rec->id)
            ->assertSet('balancer', 'recover')->assertSet('parts.recover', '12')
            ->assertSee('Takes the pieces left over')
            ->assertSeeHtml('edited(');
    }

    public function test_returned_items_opens_on_decided_and_waiting_shows_red(): void
    {
        $this->goodRecord($this->ret($this->sellDozen()));

        Livewire::actingAs($this->seller)->test(\App\Livewire\Inventory\ReturnedItems::class)
            ->assertSet('tab', 'decided')
            ->assertSeeHtml('<b style="color:var(--red)">');
        Livewire::actingAs($this->seller)->withQueryParams(['tab' => 'junk'])->test(\App\Livewire\Inventory\ReturnedItems::class)->assertSet('tab', 'decided');
        Livewire::actingAs($this->seller)->withQueryParams(['tab' => 'waiting'])->test(\App\Livewire\Inventory\ReturnedItems::class)->assertSet('tab', 'waiting');
    }
}
