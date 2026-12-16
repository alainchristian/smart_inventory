<?php

namespace App\Services\Sales;

use App\Support\RowLock;
use App\Enums\BoxStatus;
use App\Enums\PaymentMethod;
use App\Enums\SaleType;
use App\Events\Sales\SaleCompleted;
use App\Models\ActivityLog;
use App\Models\Alert;
use App\Models\Box;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SaleService
{
    // Note: completed sales with a price override do NOT get an Alert here.
    // Per business setting (price_override_threshold), only overrides that
    // exceed the threshold need owner action — and those are blocked from
    // completing directly (UnifiedPos forces a HeldSale instead, which is
    // what fires the "Price Override Needs Approval" alert). A completed
    // sale's override is therefore always within policy and shows as
    // informational-only on the Price Audit tab — no notification needed.

    public function generateSaleNumber(): string
    {
        // Held until the sale commits, so two tills can't count to the same number.
        RowLock::named('sale_number');

        $businessDay = business_today();
        $date  = $businessDay->format('Ymd');
        $count = Sale::withTrashed()->whereBetween('created_at', [$businessDay->copy()->utc(), $businessDay->copy()->endOfDay()->utc()])->count() + 1;
        $sequence = str_pad($count, 5, '0', STR_PAD_LEFT);

        return "SALE-{$date}-{$sequence}";
    }

    /**
     * Random pickup code for warehouse-direct sales — this, not sale_number,
     * is what gets barcoded on the receipt and scanned/typed at the
     * warehouse. No 0/O, 1/I/L — avoids ambiguity when typed manually as
     * the no-scanner fallback.
     */
    private function generateFulfillmentCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Sale::where('fulfillment_pickup_code', $code)->exists());

        return $code;
    }

    /**
     * Create a sale.
     * Items must pass total item quantity (not a specific box_id).
     * Boxes are selected automatically using FIFO (oldest received_at first).
     */
    public function createSale(array $data): Sale
    {
        // createSale lines mark loose items with is_full_box = false
        $this->assertLooseItemsAllowed($data['items'] ?? [], fn ($i) => ! ($i['is_full_box'] ?? false));
        $this->assertShopSellsProducts((int) ($data['shop_id'] ?? 0), $data['items'] ?? []);
        $this->assertCustomerOfShop($data);

        return DB::transaction(function () use ($data) {

            // ── Resolve payment channels ──────────────────────────────────────────
            $payments = collect($data['payments'] ?? [])
                ->filter(fn ($p) => (int) $p['amount'] > 0)
                ->values();

            if ($payments->isEmpty()) {
                // Backward compat: single method passed directly
                $payments = collect([[
                    'method'    => $data['payment_method'] instanceof PaymentMethod
                                    ? $data['payment_method']->value
                                    : ($data['payment_method'] ?? 'cash'),
                    'amount'    => 0, // will be set to total after items are summed
                    'reference' => null,
                ]]);
                $singleMethodFallback = true;
            } else {
                $singleMethodFallback = false;
            }

            $creditAmount  = (int) $payments->where('method', 'credit')->sum('amount');
            $nonCreditPaid = (int) $payments->where('method', '!=', 'credit')->sum('amount');
            $isSplit       = $payments->count() > 1;
            $hasCredit     = $creditAmount > 0;

            // Primary method for the sale record (single-method or first non-credit)
            $primaryMethod = $isSplit
                ? PaymentMethod::CASH  // placeholder for mixed; real split stored in sale_payments
                : PaymentMethod::from(
                    $payments->first()['method'] instanceof PaymentMethod
                        ? $payments->first()['method']->value
                        : $payments->first()['method']
                  );

            // ── Create the sale header ────────────────────────────────────────────
            $sale = Sale::create([
                'sale_number'      => $this->generateSaleNumber(),
                'shop_id'          => $data['shop_id'],
                'type'             => $data['type'],
                'payment_method'   => $primaryMethod,
                'sold_by'          => auth()->id(),
                'sale_date'        => now(),
                'subtotal'         => 0,
                'tax'              => $data['tax'] ?? 0,
                'discount'         => $data['discount'] ?? 0,
                'total'            => 0,
                'has_price_override' => false,
                // Customer — store both FK and denormalized strings for receipts
                'customer_id'      => $data['customer_id'] ?? null,
                'customer_name'    => $data['customer_name'] ?? null,
                'customer_phone'   => $data['customer_phone'] ?? null,
                'notes'            => $data['notes'] ?? null,
                // Payment summary
                'is_split_payment' => $isSplit,
                'amount_paid'      => $nonCreditPaid,
                'credit_amount'    => $creditAmount,
                'has_credit'       => $hasCredit,
            ]);

            $subtotal         = 0;
            $hasPriceOverride = false;

            foreach ($data['items'] as $itemData) {
                $product     = Product::findOrFail($itemData['product_id']);
                $itemsToSell = (int) $itemData['quantity'];
                $isFullBox   = (bool) ($itemData['is_full_box'] ?? false);
                $finalPrice  = (int) $itemData['price'];
                $originalPrice = $isFullBox
                    ? $product->calculateBoxPrice()
                    : $product->selling_price;

                $priceModified = $finalPrice !== $originalPrice;
                if ($priceModified) {
                    $hasPriceOverride = true;
                }

                // Box lines: whole sealed boxes; loose: opened boxes first
                $boxes = $this->shopBoxesForSale($product->id, (int) $data['shop_id'], $isFullBox);

                $remaining = $itemsToSell;

                foreach ($boxes as $box) {
                    if ($remaining <= 0) break;

                    $consume   = min($remaining, $box->items_remaining);
                    $lineTotal = $isFullBox ? $finalPrice : ($consume * $finalPrice);

                    $sale->items()->create([
                        'product_id'                   => $product->id,
                        'box_id'                       => $box->id,
                        'quantity_sold'                => $consume,
                        'is_full_box'                  => $isFullBox && $consume === $box->items_remaining,
                        'original_unit_price'          => $originalPrice,
                        'actual_unit_price'            => $finalPrice,
                        'line_total'                   => $lineTotal,
                        'price_was_modified'           => $priceModified,
                        'price_modification_reference' => $itemData['price_modification_reference'] ?? null,
                        'price_modification_reason'    => $itemData['price_modification_reason'] ?? null,
                    ]);

                    $subtotal += $lineTotal;

                    $box->consumeItems(
                        $consume,
                        "Sale: {$sale->sale_number}",
                        $sale->id,
                        'sale'
                    );

                    $remaining -= $consume;
                }

                if ($remaining > 0) {
                    throw new \Exception(
                        "Insufficient stock for {$product->name}. " .
                        "Needed {$itemsToSell} items, only " . ($itemsToSell - $remaining) . " available."
                    );
                }
            }

            $tax      = $data['tax'] ?? 0;
            $discount = $data['discount'] ?? 0;
            $total    = $subtotal + $tax - $discount;

            $sale->update([
                'subtotal'           => $subtotal,
                'total'              => $total,
                'has_price_override' => $hasPriceOverride,
            ]);

            // ── Record individual payment channel rows ────────────────────────────
            if ($singleMethodFallback) {
                // Single-method: the one payment covers the full total
                \App\Models\SalePayment::create([
                    'sale_id'        => $sale->id,
                    'payment_method' => $primaryMethod,
                    'amount'         => $total,
                    'reference'      => null,
                ]);
                $sale->update(['amount_paid' => $hasCredit ? 0 : $total]);
            } else {
                foreach ($payments as $pmt) {
                    $method = PaymentMethod::from(
                        $pmt['method'] instanceof PaymentMethod ? $pmt['method']->value : $pmt['method']
                    );
                    \App\Models\SalePayment::create([
                        'sale_id'        => $sale->id,
                        'payment_method' => $method,
                        'amount'         => (int) $pmt['amount'],
                        'reference'      => $pmt['reference'] ?? null,
                    ]);
                }
            }

            // ── Update customer credit account if credit was extended ─────────────
            if ($hasCredit && !empty($data['customer_id'])) {
                $customer = \App\Models\Customer::find($data['customer_id']);
                if ($customer) {
                    $customerService = new CustomerService();
                    $customerService->recordSalePurchase($customer, $creditAmount, $sale->shop_id);
                }
            } elseif (!empty($data['customer_id'])) {
                $customer = \App\Models\Customer::find($data['customer_id']);
                if ($customer) {
                    $customer->update(['last_purchase_at' => now()]);
                }
            }

            // ── Primary sale log ─────────────────────────────────────────────────────
            $shop = Shop::find($sale->shop_id);

            ActivityLog::create([
                'user_id'           => auth()->id(),
                'user_name'         => auth()->user()?->name,
                'action'            => 'sale_created',
                'entity_type'       => 'Sale',
                'entity_id'         => $sale->id,
                'entity_identifier' => $sale->sale_number,
                'details' => [
                    'total'        => $sale->total,
                    'shop_name'    => $shop?->name,
                    'item_count'   => count($data['items']),
                    'payment'      => $data['payment_method'] instanceof \BackedEnum
                                        ? $data['payment_method']->value
                                        : $data['payment_method'],
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->header('User-Agent'),
            ]);

            // ── Separate log if any item had a price override ─────────────────────────
            if ($hasPriceOverride) {
                ActivityLog::create([
                    'user_id'           => auth()->id(),
                    'user_name'         => auth()->user()?->name,
                    'action'            => 'price_modified',
                    'entity_type'       => 'Sale',
                    'entity_id'         => $sale->id,
                    'entity_identifier' => $sale->sale_number,
                    'details' => [
                        'total'     => $sale->total,
                        'shop_name' => $shop?->name,
                    ],
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->header('User-Agent'),
                ]);
            }

            // Event removed — App\Events\Sales\SaleCompleted has no registered listeners.
            // Re-add once a listener exists: event(new SaleCompleted($sale));

            // Invalidate analytics cache after sale creation
            Cache::flush();

            return $sale;
        });
    }

    /**
     * Create a warehouse-direct sale.
     * Boxes come from the warehouse, not the shop. Payment is collected at the shop.
     * Items are specified in full boxes only (no partial-box warehouse sales).
     */
    public function createWarehouseSale(array $data): Sale
    {
        $this->assertShopSellsProducts((int) ($data['shop_id'] ?? 0), $data['items'] ?? []);
        $this->assertCustomerOfShop($data);

        return DB::transaction(function () use ($data) {

            // ── Resolve payment channels (same as createSale) ─────────────────────
            $payments = collect($data['payments'] ?? [])
                ->filter(fn ($p) => (int) $p['amount'] > 0)
                ->values();

            $singleMethodFallback = false;
            if ($payments->isEmpty()) {
                $payments = collect([[
                    'method'    => $data['payment_method'] instanceof PaymentMethod
                                    ? $data['payment_method']->value
                                    : ($data['payment_method'] ?? 'cash'),
                    'amount'    => 0,
                    'reference' => null,
                ]]);
                $singleMethodFallback = true;
            }

            $creditAmount  = (int) $payments->where('method', 'credit')->sum('amount');
            $nonCreditPaid = (int) $payments->where('method', '!=', 'credit')->sum('amount');
            $isSplit       = $payments->count() > 1;
            $hasCredit     = $creditAmount > 0;

            $primaryMethod = $isSplit
                ? PaymentMethod::CASH
                : PaymentMethod::from(
                    $payments->first()['method'] instanceof PaymentMethod
                        ? $payments->first()['method']->value
                        : $payments->first()['method']
                  );

            $warehouseId = (int) $data['source_warehouse_id'];

            // ── Create the sale header ────────────────────────────────────────────
            $sale = Sale::create([
                'sale_number'                => $this->generateSaleNumber(),
                'shop_id'                    => $data['shop_id'],
                'type'                       => SaleType::FULL_BOX,
                'payment_method'             => $primaryMethod,
                'sold_by'                    => auth()->id(),
                'sale_date'                  => now(),
                'subtotal'                   => 0,
                'tax'                        => 0,
                'discount'                   => 0,
                'total'                      => 0,
                'has_price_override'         => false,
                'customer_id'                => $data['customer_id'] ?? null,
                'customer_name'              => $data['customer_name'] ?? null,
                'customer_phone'             => $data['customer_phone'] ?? null,
                'notes'                      => $data['notes'] ?? null,
                'is_split_payment'           => $isSplit,
                'amount_paid'                => $nonCreditPaid,
                'credit_amount'              => $creditAmount,
                'has_credit'                 => $hasCredit,
                // Fulfillment fields
                'fulfillment_type'           => 'warehouse_direct',
                'source_warehouse_id'        => $warehouseId,
                'fulfillment_status'         => 'pending',
                'fulfillment_method'         => $data['fulfillment_method'],
                'fulfillment_transporter_id' => $data['fulfillment_transporter_id'] ?? null,
                'fulfillment_notes'          => $data['fulfillment_notes'] ?? null,
                'fulfillment_pickup_code'    => $this->generateFulfillmentCode(),
            ]);

            $subtotal = 0;

            foreach ($data['items'] as $itemData) {
                $product    = Product::findOrFail($itemData['product_id']);
                $boxesNeeded = (int) $itemData['boxes'];
                $boxPrice   = (int) $itemData['price']; // price per box

                // Select boxes FIFO from warehouse
                $boxes = Box::where('product_id', $product->id)
                    ->where('location_type', 'warehouse')
                    ->where('location_id', $warehouseId)
                    ->where('status', 'full')   // sealed boxes only — opened ones sell by item
                    ->where('items_remaining', '>', 0)
                    ->orderBy('received_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->limit($boxesNeeded)
                    ->lockForUpdate()   // two tills must not take the same box
                    ->get();

                if ($boxes->count() < $boxesNeeded) {
                    throw new \Exception(
                        "Insufficient warehouse stock for {$product->name}. " .
                        "Needed {$boxesNeeded} boxes, only {$boxes->count()} available."
                    );
                }

                $priceModified  = (bool) ($itemData['price_modified'] ?? false);
                $priceReason    = $itemData['price_modification_reason'] ?? null;
                // Box-total prices, matching line_total's scale — every other
                // full-box write path (createSale, createMixedSale's shop
                // branch) stores original/actual_unit_price as the box price,
                // not per-item, and every reader (Price Audit Trail, receipts)
                // assumes that. Storing a per-item value here broke both.
                $originalBoxPrice = $product->calculateBoxPrice();

                foreach ($boxes as $box) {
                    $itemsConsumed = $box->items_remaining;
                    $lineTotal     = $boxPrice;

                    $sale->items()->create([
                        'product_id'                 => $product->id,
                        'box_id'                     => $box->id,
                        'quantity_sold'              => $itemsConsumed,
                        'is_full_box'                => true,
                        'original_unit_price'        => $originalBoxPrice,
                        'actual_unit_price'          => $boxPrice,
                        'line_total'                 => $lineTotal,
                        'price_was_modified'         => $priceModified,
                        'price_modification_reason'  => $priceReason,
                    ]);

                    $subtotal += $lineTotal;

                    // Consume box and record movement as 'direct_sale'
                    \App\Models\BoxMovement::create([
                        'box_id'             => $box->id,
                        'from_location_type' => 'warehouse',
                        'from_location_id'   => $warehouseId,
                        'to_location_type'   => null,
                        'to_location_id'     => null,
                        'movement_type'      => 'direct_sale',
                        'moved_by'           => auth()->id(),
                        'moved_at'           => now(),
                        'reference_type'     => 'sale',
                        'reference_id'       => $sale->id,
                        'reason'             => "Warehouse direct sale: {$sale->sale_number}",
                        'items_moved'        => $itemsConsumed,
                    ]);

                    $box->update([
                        'items_remaining' => 0,
                        'status'          => BoxStatus::EMPTY,
                    ]);
                }
            }

            $hasPriceOverride = collect($data['items'])->contains(
                fn ($i) => (bool) ($i['price_modified'] ?? false)
            );

            $sale->update([
                'subtotal'           => $subtotal,
                'total'              => $subtotal,
                'has_price_override' => $hasPriceOverride,
            ]);

            // ── Record payment rows ───────────────────────────────────────────────
            if ($singleMethodFallback) {
                \App\Models\SalePayment::create([
                    'sale_id'        => $sale->id,
                    'payment_method' => $primaryMethod,
                    'amount'         => $subtotal,
                    'reference'      => null,
                ]);
                $sale->update(['amount_paid' => $hasCredit ? 0 : $subtotal]);
            } else {
                foreach ($payments as $pmt) {
                    $method = PaymentMethod::from(
                        $pmt['method'] instanceof PaymentMethod ? $pmt['method']->value : $pmt['method']
                    );
                    \App\Models\SalePayment::create([
                        'sale_id'        => $sale->id,
                        'payment_method' => $method,
                        'amount'         => (int) $pmt['amount'],
                        'reference'      => $pmt['reference'] ?? null,
                    ]);
                }
            }

            // ── Credit handling ───────────────────────────────────────────────────
            if ($hasCredit && !empty($data['customer_id'])) {
                $customer = \App\Models\Customer::find($data['customer_id']);
                if ($customer) {
                    (new CustomerService())->recordSalePurchase($customer, $creditAmount, $sale->shop_id);
                }
            } elseif (!empty($data['customer_id'])) {
                $customer = \App\Models\Customer::find($data['customer_id']);
                $customer?->update(['last_purchase_at' => now()]);
            }

            // ── Activity log ──────────────────────────────────────────────────────
            $shop = Shop::find($sale->shop_id);

            ActivityLog::create([
                'user_id'           => auth()->id(),
                'user_name'         => auth()->user()?->name,
                'action'            => 'warehouse_direct_sale',
                'entity_type'       => 'Sale',
                'entity_id'         => $sale->id,
                'entity_identifier' => $sale->sale_number,
                'details' => [
                    'total'          => $sale->total,
                    'shop_name'      => $shop?->name,
                    'warehouse_id'   => $warehouseId,
                    'item_count'     => count($data['items']),
                    'fulfillment'    => $data['fulfillment_method'],
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->header('User-Agent'),
            ]);

            if ($hasPriceOverride) {
                ActivityLog::create([
                    'user_id'           => auth()->id(),
                    'user_name'         => auth()->user()?->name,
                    'action'            => 'price_modified',
                    'entity_type'       => 'Sale',
                    'entity_id'         => $sale->id,
                    'entity_identifier' => $sale->sale_number,
                    'details'           => ['total' => $sale->total, 'shop_name' => $shop?->name],
                    'ip_address'        => request()->ip(),
                    'user_agent'        => request()->header('User-Agent'),
                ]);
            }

            Cache::flush();

            return $sale;
        });
    }

    /**
     * Create a sale from a mixed cart (shop stock + warehouse stock combined).
     * Shop items use FIFO consumeItems(); warehouse items use direct_sale BoxMovement.
     * If any warehouse items exist, fulfillment fields are set on the Sale.
     */
    public function createMixedSale(array $data): Sale
    {
        // Loose items (shop or warehouse stock) only for categories the owner ticked
        $this->assertLooseItemsAllowed(
            $data['items'] ?? [],
            fn ($i) => ($i['mode'] ?? 'box') === 'item'
        );
        $this->assertShopSellsProducts((int) ($data['shop_id'] ?? 0), $data['items'] ?? []);
        $this->assertCustomerOfShop($data);

        return DB::transaction(function () use ($data) {

            // ── Resolve payment channels ──────────────────────────────────────────
            $payments = collect($data['payments'] ?? [])
                ->filter(fn ($p) => (int) $p['amount'] > 0)
                ->values();

            $singleMethodFallback = false;
            if ($payments->isEmpty()) {
                $payments = collect([[
                    'method'    => $data['payment_method'] ?? 'cash',
                    'amount'    => 0,
                    'reference' => null,
                ]]);
                $singleMethodFallback = true;
            }

            $creditAmount  = (int) $payments->where('method', 'credit')->sum('amount');
            $nonCreditPaid = (int) $payments->where('method', '!=', 'credit')->sum('amount');
            $isSplit       = $payments->count() > 1;
            $hasCredit     = $creditAmount > 0;

            $primaryMethod = $isSplit
                ? PaymentMethod::CASH
                : PaymentMethod::from(
                    $payments->first()['method'] instanceof PaymentMethod
                        ? $payments->first()['method']->value
                        : $payments->first()['method']
                  );

            // ── Separate items by source ──────────────────────────────────────────
            $shopItems      = array_values(array_filter($data['items'], fn ($i) => ($i['source'] ?? 'shop') === 'shop'));
            $warehouseItems = array_values(array_filter($data['items'], fn ($i) => ($i['source'] ?? '') === 'warehouse'));
            $hasWarehouse   = count($warehouseItems) > 0;
            $warehouseId    = $hasWarehouse ? (int) ($data['source_warehouse_id'] ?? 0) : null;

            // ── Determine SaleType ────────────────────────────────────────────────
            $hasFullBox  = collect($data['items'])->contains(fn ($i) => ($i['mode'] ?? 'box') === 'box');
            $hasItemMode = collect($data['items'])->contains(fn ($i) => in_array($i['mode'] ?? 'box', ['item', LooseBoxService::MODE], true));
            $saleType = ($hasFullBox && $hasItemMode)
                ? SaleType::MIXED
                : ($hasItemMode ? SaleType::INDIVIDUAL_ITEMS : SaleType::FULL_BOX);

            // ── Create the sale header ────────────────────────────────────────────
            $sale = Sale::create([
                'sale_number'      => $this->generateSaleNumber(),
                'shop_id'          => $data['shop_id'],
                'type'             => $saleType,
                'payment_method'   => $primaryMethod,
                'sold_by'          => auth()->id(),
                'sale_date'        => now(),
                'subtotal'         => 0,
                'tax'              => $data['tax'] ?? 0,
                'discount'         => $data['discount'] ?? 0,
                'total'            => 0,
                'has_price_override' => false,
                'customer_id'      => $data['customer_id'] ?? null,
                'customer_name'    => $data['customer_name'] ?? null,
                'customer_phone'   => $data['customer_phone'] ?? null,
                'notes'            => $data['notes'] ?? null,
                'is_split_payment' => $isSplit,
                'amount_paid'      => $nonCreditPaid,
                'credit_amount'    => $creditAmount,
                'has_credit'       => $hasCredit,
                // Fulfillment — only set when warehouse items are present
                'fulfillment_type'           => $hasWarehouse ? 'warehouse_direct' : 'shop',
                'source_warehouse_id'        => $hasWarehouse ? $warehouseId : null,
                'fulfillment_status'         => $hasWarehouse ? 'pending' : null,
                'fulfillment_method'         => $hasWarehouse ? ($data['fulfillment_method'] ?? null) : null,
                'fulfillment_transporter_id' => $hasWarehouse ? ($data['fulfillment_transporter_id'] ?? null) : null,
                'fulfillment_notes'          => $hasWarehouse ? ($data['fulfillment_notes'] ?? null) : null,
                'fulfillment_pickup_code'    => $hasWarehouse ? $this->generateFulfillmentCode() : null,
            ]);

            $subtotal         = 0;
            $hasPriceOverride = false;

            // ── Short boxes first: they take their exact box, loose lines then use the rest ──
            $isShort = fn ($i) => ($i['mode'] ?? '') === ShortBoxService::KIND;
            foreach (array_values(array_filter($shopItems, $isShort)) as $itemData) {
                $subtotal += app(ShortBoxService::class)->sellInSale($sale, (int) ($itemData['box_id'] ?? 0), (int) $data['shop_id']);
            }
            $shopItems = array_values(array_filter($shopItems, fn ($i) => ! $isShort($i)));

            // ── Damaged clearance lines: fixed price per piece from the owner's decision ──
            $isClear = fn ($i) => ($i['mode'] ?? '') === ClearanceService::MODE;
            foreach (array_values(array_filter($shopItems, $isClear)) as $itemData) {
                $subtotal += app(ClearanceService::class)->sellInSale($sale, (int) ($itemData['damaged_good_id'] ?? 0), (int) $itemData['qty'], (int) $data['shop_id']);
            }
            $shopItems = array_values(array_filter($shopItems, fn ($i) => ! $isClear($i)));

            // ── Loose boxes: pieces of an opened box of a box-only product, priced by the box ──
            $isLooseBox = fn ($i) => ($i['mode'] ?? '') === LooseBoxService::MODE;
            foreach (array_values(array_filter($shopItems, $isLooseBox)) as $itemData) {
                $whole = (bool) ($itemData['whole'] ?? false);
                [$lineTotal, $modified] = app(LooseBoxService::class)->sellInSale(
                    $sale, (int) ($itemData['box_id'] ?? 0),
                    $whole ? (int) $itemData['qty'] * max(1, (int) ($itemData['unit_size'] ?? 1)) : (int) $itemData['qty'],
                    (int) $data['shop_id'],
                    // A changed price counts only when the line says so (with a reason); otherwise the box's own price
                    ! empty($itemData['price_modified']) ? (int) $itemData['price'] : null,
                    $whole, $itemData['price_modification_reason'] ?? null
                );
                $subtotal += $lineTotal;
                $hasPriceOverride = $hasPriceOverride || $modified;
            }
            $shopItems = array_values(array_filter($shopItems, fn ($i) => ! $isLooseBox($i)));

            // ── Shop items (FIFO consumeItems path) ───────────────────────────────
            foreach ($shopItems as $itemData) {
                $product    = Product::findOrFail($itemData['product_id']);
                $isFullBox  = ($itemData['mode'] ?? 'box') === 'box';
                // Loose lines: a single piece, or a pack (Dozen = 12 pieces) at the pack's price
                $unit = $isFullBox ? null : $this->resolveLooseUnit($product, $itemData);
                $itemsToSell = $isFullBox
                    ? (int) $itemData['qty'] * (int) $product->items_per_box
                    : (int) $itemData['qty'] * $unit['size'];
                $finalPrice    = (int) $itemData['price'];            // per box / piece / pack
                $originalPrice = $isFullBox
                    ? $product->calculateBoxPrice()
                    : $unit['price'];
                $looseTotal    = $isFullBox ? 0 : (int) $itemData['qty'] * $finalPrice;
                $piecesTaken   = 0;
                $allocated     = 0;

                if ($finalPrice !== $originalPrice) {
                    $hasPriceOverride = true;
                }

                // Box lines take whole SEALED boxes only (an opened box is never
                // sold at the box price); loose lines empty opened boxes first.
                $boxes = $this->shopBoxesForSale($product->id, (int) $data['shop_id'], $isFullBox);
                if ($isFullBox && $boxes->count() < (int) $itemData['qty']) {
                    throw new \Exception(
                        "Insufficient shop stock for {$product->name}. " .
                        "Needed {$itemData['qty']} sealed boxes, only {$boxes->count()} available."
                    );
                }
                if ($isFullBox) {
                    // One row per whole box, whatever that box's own size
                    $boxes       = $boxes->take((int) $itemData['qty']);
                    $itemsToSell = (int) $boxes->sum('items_remaining');
                }

                $remaining = $itemsToSell;

                foreach ($boxes as $box) {
                    if ($remaining <= 0) break;
                    $consume = min($remaining, $box->items_remaining);
                    if ($isFullBox) {
                        $lineTotal = $finalPrice;
                    } else {
                        // A loose line can span boxes (5 pieces of a dozen from one, 7 from
                        // the next): split its total by pieces, rounding so rows add up exactly.
                        $piecesTaken += $consume;
                        $lineTotal    = (int) round($looseTotal * $piecesTaken / $itemsToSell) - $allocated;
                        $allocated   += $lineTotal;
                    }

                    $sale->items()->create([
                        'product_id'                => $product->id,
                        'box_id'                    => $box->id,
                        'quantity_sold'             => $consume,
                        'is_full_box'               => $isFullBox && $consume === $box->items_remaining,
                        'sell_unit_name'            => $unit['name'] ?? null,
                        'sell_unit_size'            => isset($unit['name']) ? $unit['size'] : null,
                        'original_unit_price'       => $originalPrice,
                        'actual_unit_price'         => $finalPrice,
                        'line_total'                => $lineTotal,
                        'price_was_modified'        => $finalPrice !== $originalPrice,
                        'price_modification_reason' => $itemData['price_modification_reason'] ?? null,
                    ]);

                    $subtotal += $lineTotal;
                    $box->consumeItems($consume, "Sale: {$sale->sale_number}", $sale->id, 'sale');
                    $remaining -= $consume;
                }

                if ($remaining > 0) {
                    throw new \Exception(
                        "Insufficient shop stock for {$product->name}. " .
                        "Needed {$itemsToSell} items, only " . ($itemsToSell - $remaining) . " available."
                    );
                }
            }

            // ── Warehouse items (direct_sale BoxMovement path) ────────────────────
            foreach ($warehouseItems as $itemData) {
                // A loose box at the warehouse: that exact box, handed over in the Fulfillment queue
                if (($itemData['mode'] ?? '') === LooseBoxService::MODE) {
                    $whole = (bool) ($itemData['whole'] ?? false);
                    [$lineTotal, $modified] = app(LooseBoxService::class)->sellInSale(
                        $sale, (int) ($itemData['box_id'] ?? 0),
                        $whole ? (int) $itemData['qty'] * max(1, (int) ($itemData['unit_size'] ?? 1)) : (int) $itemData['qty'],
                        (int) $warehouseId,
                        ! empty($itemData['price_modified']) ? (int) $itemData['price'] : null,
                        $whole, $itemData['price_modification_reason'] ?? null, 'warehouse'
                    );
                    $subtotal += $lineTotal;
                    $hasPriceOverride = $hasPriceOverride || $modified;
                    continue;
                }
                if (($itemData['mode'] ?? 'box') === 'item') {
                    $subtotal += $this->sellWarehouseLooseItems($sale, $itemData, $warehouseId, $hasPriceOverride);
                    continue;
                }

                $product     = Product::findOrFail($itemData['product_id']);
                $boxesNeeded = (int) $itemData['qty'];
                $boxPrice    = (int) $itemData['price'];

                $boxes = Box::where('product_id', $product->id)
                    ->where('location_type', 'warehouse')
                    ->where('location_id', $warehouseId)
                    ->where('status', 'full')   // sealed boxes only — opened ones sell by item
                    ->where('items_remaining', '>', 0)
                    ->orderBy('received_at', 'asc')
                    ->orderBy('id', 'asc')
                    ->limit($boxesNeeded)
                    ->lockForUpdate()   // two tills must not take the same box
                    ->get();

                if ($boxes->count() < $boxesNeeded) {
                    throw new \Exception(
                        "Insufficient warehouse stock for {$product->name}. " .
                        "Needed {$boxesNeeded} full boxes, only {$boxes->count()} available."
                    );
                }

                $priceModified   = (bool) ($itemData['price_modified'] ?? false);
                if ($priceModified) $hasPriceOverride = true;
                // Box-total prices — see the matching comment in
                // createWarehouseSale() above for why this must not be per-item.
                $originalBoxPrice = $product->calculateBoxPrice();

                foreach ($boxes as $box) {
                    $itemsConsumed = $box->items_remaining;

                    $sale->items()->create([
                        'product_id'                => $product->id,
                        'box_id'                    => $box->id,
                        'quantity_sold'             => $itemsConsumed,
                        'is_full_box'               => true,
                        'original_unit_price'       => $originalBoxPrice,
                        'actual_unit_price'         => $boxPrice,
                        'line_total'                => $boxPrice,
                        'price_was_modified'        => $priceModified,
                        'price_modification_reason' => $itemData['price_modification_reason'] ?? null,
                    ]);

                    $subtotal += $boxPrice;

                    \App\Models\BoxMovement::create([
                        'box_id'             => $box->id,
                        'from_location_type' => 'warehouse',
                        'from_location_id'   => $warehouseId,
                        'to_location_type'   => null,
                        'to_location_id'     => null,
                        'movement_type'      => 'direct_sale',
                        'moved_by'           => auth()->id(),
                        'moved_at'           => now(),
                        'reference_type'     => 'sale',
                        'reference_id'       => $sale->id,
                        'reason'             => "Mixed sale: {$sale->sale_number}",
                        'items_moved'        => $itemsConsumed,
                    ]);

                    $box->update([
                        'items_remaining' => 0,
                        'status'          => BoxStatus::EMPTY,
                    ]);
                }
            }

            $tax      = $data['tax'] ?? 0;
            $discount = $data['discount'] ?? 0;
            $total    = $subtotal + $tax - $discount;

            $sale->update([
                'subtotal'           => $subtotal,
                'total'              => $total,
                'has_price_override' => $hasPriceOverride,
            ]);

            // ── Record payment rows ───────────────────────────────────────────────
            if ($singleMethodFallback) {
                \App\Models\SalePayment::create([
                    'sale_id'        => $sale->id,
                    'payment_method' => $primaryMethod,
                    'amount'         => $total,
                    'reference'      => null,
                ]);
                $sale->update(['amount_paid' => $hasCredit ? 0 : $total]);
            } else {
                foreach ($payments as $pmt) {
                    $method = PaymentMethod::from(
                        $pmt['method'] instanceof PaymentMethod ? $pmt['method']->value : $pmt['method']
                    );
                    \App\Models\SalePayment::create([
                        'sale_id'        => $sale->id,
                        'payment_method' => $method,
                        'amount'         => (int) $pmt['amount'],
                        'reference'      => $pmt['reference'] ?? null,
                    ]);
                }
            }

            // ── Customer credit ───────────────────────────────────────────────────
            if ($hasCredit && !empty($data['customer_id'])) {
                $customer = \App\Models\Customer::find($data['customer_id']);
                if ($customer) {
                    (new CustomerService())->recordSalePurchase($customer, $creditAmount, $sale->shop_id);
                }
            } elseif (!empty($data['customer_id'])) {
                $customer = \App\Models\Customer::find($data['customer_id']);
                $customer?->update(['last_purchase_at' => now()]);
            }

            // ── Activity log ──────────────────────────────────────────────────────
            $shop = Shop::find($sale->shop_id);
            ActivityLog::create([
                'user_id'           => auth()->id(),
                'user_name'         => auth()->user()?->name,
                'action'            => $hasWarehouse ? 'mixed_sale_created' : 'sale_created',
                'entity_type'       => 'Sale',
                'entity_id'         => $sale->id,
                'entity_identifier' => $sale->sale_number,
                'details' => [
                    'total'           => $sale->total,
                    'shop_name'       => $shop?->name,
                    'shop_items'      => count($shopItems),
                    'warehouse_items' => count($warehouseItems),
                    'fulfillment'     => $hasWarehouse ? ($data['fulfillment_method'] ?? null) : null,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->header('User-Agent'),
            ]);

            if ($hasPriceOverride) {
                ActivityLog::create([
                    'user_id'           => auth()->id(),
                    'user_name'         => auth()->user()?->name,
                    'action'            => 'price_modified',
                    'entity_type'       => 'Sale',
                    'entity_id'         => $sale->id,
                    'entity_identifier' => $sale->sale_number,
                    'details'           => ['total' => $sale->total, 'shop_name' => $shop?->name],
                    'ip_address'        => request()->ip(),
                    'user_agent'        => request()->header('User-Agent'),
                ]);
            }

            Cache::flush();
            return $sale;
        });
    }

    /**
     * Loose items from warehouse stock (ticked categories only — guarded
     * above). Takes from already-opened boxes first, then the oldest sealed
     * box, so the warehouse opens as few boxes as possible. Logged as
     * direct_sale movements like warehouse box sales. Returns the line total.
     */
    private function sellWarehouseLooseItems(Sale $sale, array $itemData, int $warehouseId, bool &$hasPriceOverride): int
    {
        $product       = Product::findOrFail($itemData['product_id']);
        $unit          = $this->resolveLooseUnit($product, $itemData);
        $itemsToSell   = (int) $itemData['qty'] * $unit['size'];
        $finalPrice    = (int) $itemData['price'];               // per piece or per pack
        $originalPrice = $unit['price'];
        $looseTotal    = (int) $itemData['qty'] * $finalPrice;
        if ($finalPrice !== $originalPrice) {
            $hasPriceOverride = true;
        }

        $boxes = Box::where('product_id', $product->id)
            ->where('location_type', 'warehouse')
            ->where('location_id', $warehouseId)
            ->whereIn('status', ['full', 'partial'])
            ->where('items_remaining', '>', 0)
            ->orderByRaw("CASE WHEN status = 'partial' THEN 0 ELSE 1 END")
            ->orderBy('received_at', 'asc')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get();

        $remaining = $itemsToSell;
        $lineSum   = 0;
        $taken     = 0;

        foreach ($boxes as $box) {
            if ($remaining <= 0) {
                break;
            }
            $take      = min($remaining, $box->items_remaining);
            $taken    += $take;
            // Split the line total by pieces across boxes; rows add up exactly
            $lineTotal = (int) round($looseTotal * $taken / $itemsToSell) - $lineSum;

            $sale->items()->create([
                'product_id'                => $product->id,
                'box_id'                    => $box->id,
                'quantity_sold'             => $take,
                'is_full_box'               => false,
                'sell_unit_name'            => $unit['name'],
                'sell_unit_size'            => $unit['name'] ? $unit['size'] : null,
                'original_unit_price'       => $originalPrice,
                'actual_unit_price'         => $finalPrice,
                'line_total'                => $lineTotal,
                'price_was_modified'        => $finalPrice !== $originalPrice,
                'price_modification_reason' => $itemData['price_modification_reason'] ?? null,
            ]);

            $left = $box->items_remaining - $take;
            \App\Models\BoxMovement::create([
                'box_id'             => $box->id,
                'from_location_type' => 'warehouse',
                'from_location_id'   => $warehouseId,
                'to_location_type'   => null,
                'to_location_id'     => null,
                'movement_type'      => 'direct_sale',
                'moved_by'           => auth()->id(),
                'moved_at'           => now(),
                'reference_type'     => 'sale',
                'reference_id'       => $sale->id,
                'reason'             => "Mixed sale (loose items): {$sale->sale_number}",
                'items_moved'        => $take,
            ]);
            $box->update([
                'items_remaining' => $left,
                'status'          => $left === 0 ? BoxStatus::EMPTY : BoxStatus::PARTIAL,
            ]);

            $lineSum   += $lineTotal;
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new \Exception(
                "Insufficient warehouse stock for {$product->name}. " .
                "Needed {$itemsToSell} items, only " . ($itemsToSell - $remaining) . ' available.'
            );
        }

        return $lineSum;
    }

    /**
     * Shop boxes a sale line draws from, locked for the transaction.
     * Box lines: sealed boxes only, oldest first — an opened box is never sold
     * at the box price. Loose lines: opened boxes first, then the oldest
     * sealed one, so the shop opens as few boxes as possible.
     */
    private function shopBoxesForSale(int $productId, int $shopId, bool $sealedOnly): \Illuminate\Support\Collection
    {
        $query = Box::where('product_id', $productId)
            ->where('location_type', 'shop')
            ->where('location_id', $shopId)
            ->where('items_remaining', '>', 0);

        if ($sealedOnly) {
            $query->where('status', 'full');
        } else {
            $query->whereIn('status', ['full', 'partial'])
                ->orderByRaw("CASE WHEN status = 'partial' THEN 0 ELSE 1 END");
        }

        return $query->orderBy('received_at', 'asc')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->get();
    }

    /**
     * The unit a loose line is sold in, from the DB (never the client):
     * size 1 = a single piece (only if the product allows it), otherwise one
     * of the product's packs, looked up by size. Returns name (null for a
     * piece), size in pieces and catalog price per unit.
     */
    private function resolveLooseUnit(Product $product, array $itemData): array
    {
        $size = max(1, (int) ($itemData['unit_size'] ?? 1));

        if ($size === 1) {
            if (! $product->sell_single_pieces) {
                throw new \DomainException("{$product->name} isn't sold by the single piece — choose one of its packs.");
            }
            return ['name' => null, 'size' => 1, 'price' => (int) $product->selling_price];
        }

        $unit = $product->sellUnits()->where('size', $size)->first();
        if (! $unit) {
            throw new \DomainException("{$product->name} has no pack of {$size} pieces.");
        }

        return ['name' => $unit->name, 'size' => (int) $unit->size, 'price' => (int) $unit->price];
    }

    /** A sale can only name one of the selling shop's own customers. */
    private function assertCustomerOfShop(array $data): void
    {
        if (empty($data['customer_id'])) {
            return;
        }
        if (! \App\Models\Customer::forShop((int) ($data['shop_id'] ?? 0))->whereKey($data['customer_id'])->exists()) {
            throw new \DomainException('This customer belongs to another shop. Choose or register one of this shop\'s customers.');
        }
    }

    /**
     * A specialised shop can only sell its categories — from its own stock or
     * the warehouse, including stock it already holds from before it was
     * specialised (that is sent back via Return to warehouse instead).
     */
    private function assertShopSellsProducts(int $shopId, array $items): void
    {
        $shop = Shop::find($shopId);
        if (! $shop || $shop->sellableCategoryIds() === null) {
            return;
        }

        foreach ($items as $item) {
            $product = Product::with('category:id,name')->find($item['product_id'] ?? null);
            if ($product && ! $shop->sellsProduct($product)) {
                throw new \DomainException(
                    "{$shop->name} doesn't sell " . ($product->category?->name ?? 'uncategorised products')
                    . " — {$product->name} can't be sold here."
                );
            }
        }
    }

    /**
     * Server-side guard for the owner's per-category rule: a loose-item line
     * for a category that is sold by full box only is rejected, whatever the
     * POS sent (the POS checks too, but its state is client-mutable).
     */
    private function assertLooseItemsAllowed(array $items, callable $isLooseItem): void
    {
        $settings = app(\App\Services\SettingsService::class);

        foreach ($items as $item) {
            if (! $isLooseItem($item)) {
                continue;
            }
            $product = Product::with('category:id,name')->find($item['product_id'] ?? null);
            if ($product && ! $settings->categoryAllowsIndividualSales($product->category_id)) {
                throw new \DomainException(
                    "{$product->name} can only be sold by full box — "
                    . ($product->category?->name ?? 'its category') . ' is not sold by item.'
                );
            }
        }
    }

    public function voidSale(Sale $sale, string $reason): Sale
    {
        if ($sale->voided_at) {
            throw new \Exception('Sale is already voided');
        }

        return DB::transaction(function () use ($sale, $reason) {
            $sale->update([
                'voided_at' => now(),
                'voided_by' => auth()->id(),
                'void_reason' => $reason,
                // A voided sale must never remain dispatchable — without this,
                // a warehouse-direct sale voided after packing but before
                // pickup would still sit in the fulfillment queue.
                'fulfillment_status' => $sale->fulfillment_status === 'pending'
                    ? 'cancelled'
                    : $sale->fulfillment_status,
            ]);

            // Return items to inventory
            foreach ($sale->items as $item) {
                if ($item->box_id) {
                    $box = Box::find($item->box_id);
                    if ($box) {
                        $box->increment('items_remaining', $item->quantity_sold);

                        // Update box status
                        if ($box->items_remaining >= $box->items_total) {
                            $box->update(['status' => BoxStatus::FULL]);
                        } else {
                            $box->update(['status' => BoxStatus::PARTIAL]);
                        }
                    }
                }
            }

            // Reverse any credit this sale put on the customer's tab at this shop
            $creditReversed = 0;
            $creditAmount   = (int) $sale->payments()->where('payment_method', 'credit')->sum('amount');
            if ($creditAmount > 0 && $sale->customer_id && $sale->shop_id && ($customer = $sale->customer)) {
                $creditReversed = app(CustomerCreditLedger::class)->reverse($customer, $sale->shop_id, $creditAmount);
            }

            $shop = Shop::find($sale->shop_id);

            ActivityLog::create([
                'user_id'           => auth()->id(),
                'user_name'         => auth()->user()?->name,
                'action'            => 'sale_voided',
                'entity_type'       => 'Sale',
                'entity_id'         => $sale->id,
                'entity_identifier' => $sale->sale_number,
                'details' => [
                    'shop_id'         => $sale->shop_id,
                    'reason'          => $reason,
                    'total'           => $sale->total,
                    'shop_name'       => $shop?->name,
                    'customer'        => $sale->customer?->name,
                    'items_restocked' => (int) $sale->items->sum('quantity_sold'),
                    'credit_reversed' => $creditReversed,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->header('User-Agent'),
            ]);

            // Invalidate analytics cache after voiding sale
            Cache::flush();

            return $sale;
        });
    }

    public function approvePriceOverride(Sale $sale, string $reason): Sale
    {
        if (!$sale->has_price_override) {
            throw new \Exception('Sale does not have price overrides');
        }

        $sale->update([
            'price_override_approved_by' => auth()->id(),
            'price_override_approved_at' => now(),
            'price_override_reason' => $reason,
        ]);

        $shop = Shop::find($sale->shop_id);

        ActivityLog::create([
            'user_id'           => auth()->id(),
            'user_name'         => auth()->user()?->name,
            'action'            => 'price_override_approved',
            'entity_type'       => 'Sale',
            'entity_id'         => $sale->id,
            'entity_identifier' => $sale->sale_number,
            'details' => [
                'reason'    => $reason,
                'total'     => $sale->total,
                'shop_name' => $shop?->name,
            ],
            'ip_address' => request()->ip(),
            'user_agent' => request()->header('User-Agent'),
        ]);

        Alert::where('entity_type', 'Sale')
            ->where('entity_id', $sale->id)
            ->where('is_resolved', false)
            ->each(fn ($a) => $a->markAsResolved());

        // Invalidate analytics cache after approving price override
        Cache::flush();

        return $sale;
    }
}
