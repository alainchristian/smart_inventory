<?php

namespace App\Livewire\Shop\Returns;

use App\Enums\ReturnReason;
use App\Models\Sale;
use App\Models\Shop;
use App\Services\Returns\ReturnService;
use Livewire\Component;
use Livewire\Attributes\Locked;

class ProcessReturn extends Component
{
    use \App\Livewire\Concerns\RequiresOpenSession;
    // Shop
    #[Locked]
    public $shopId;
    public $shopName;

    // Step tracking
    public $currentStep = 1; // 1: Select Sale, 2: Select Items, 3: Return Details

    // Sale linking (required) — store ID, not model
    public $saleSearch = '';
    public $linkedSaleId = null;
    public $saleSearchResults = []; // stored as array, not collection
    public $showSaleSearchDropdown = false;
    public $showQuickSales = false;
    public $saleAgeWarning = false;
    public $salePeriod = 'today';

    // Return items — selected from the sale
    public $items = [];

    // Return details
    public $reason = 'customer_request';
    public $customerName = '';
    public $customerPhone = '';
    public $isExchange = false;
    public $refundMethod = 'cash';
    public $notes = '';

    // Confirmation
    public $showConfirmation = false;
    public $showReceiptPreview = false;

    // Flags
    public $requiresApproval = false;
    public $existingReturnWarning = null;

    protected $rules = [
        'linkedSaleId' => 'required',
        'reason' => 'required|in:defective,wrong_item,damaged,expired,customer_request,other',
        'customerName' => 'nullable|string|max:255',
        'customerPhone' => 'nullable|string|max:20',
        'isExchange' => 'boolean',
        'refundMethod' => 'required_if:isExchange,false|in:cash,card,mobile_money,bank_transfer,credit_balance',
        'notes' => 'nullable|string',
        'items' => 'required|array|min:1',
        'items.*.original_sale_item_id' => 'required|integer',
        'items.*.qty_returned' => 'required|integer|min:1',
        'items.*.qty_damaged' => 'required|integer|min:0',
        'items.*.condition' => 'required|in:good,partially_damaged,fully_damaged',
    ];

    protected $messages = [
        'linkedSaleId.required' => 'You must link a sale before processing a return.',
        'items.required' => 'You must select at least one item to return.',
        'items.min' => 'You must select at least one item to return.',
    ];

    public function mount()
    {
        $shopId = $this->shopId ?? auth()->user()->location_id;
        if (!$this->checkSession($shopId)) {
            return;
        }

        $user = auth()->user();

        if (!$user->isShopManager()) {
            abort(403, 'Only shop managers can process returns.');
        }

        $this->shopId = $user->location_id;
        $shop = Shop::find($this->shopId);
        $this->shopName = $shop->name ?? 'Unknown Shop';
    }

    /**
     * Load the linked sale fresh from DB (never stored as public property).
     */
    protected function getLinkedSale()
    {
        if (!$this->linkedSaleId) return null;

        return Sale::where('id', $this->linkedSaleId)
            ->where('shop_id', $this->shopId)
            ->with('items.product')
            ->first();
    }

    /**
     * How much of a refund can go against the customer's debt instead of
     * being paid out: only when the linked sale was (partly) on credit and
     * the customer still owes THIS shop. 0 = "Reduce credit balance" is not offered.
     */
    public function getCreditRefundAvailableProperty(): int
    {
        $sale = $this->getLinkedSale();
        if (! $sale || ! $sale->customer_id) {
            return 0;
        }
        if (! $sale->payments()->where('payment_method', 'credit')->exists()) {
            return 0;
        }

        return app(\App\Services\Sales\CustomerCreditLedger::class)->balanceAt($sale->customer_id, (int) $this->shopId);
    }

    // --- Step 1: Search and Select Sale ---

    public function updatedSaleSearch()
    {
        $this->searchSales();
    }

    public function searchSales()
    {
        if (strlen($this->saleSearch) < 2) {
            $this->saleSearchResults = [];
            $this->showSaleSearchDropdown = false;
            $this->showQuickSales = false;
            return;
        }

        // Convert to array to avoid Livewire model serialization issues
        $this->saleSearchResults = Sale::where('shop_id', $this->shopId)
            ->whereNull('voided_at')
            ->where(function ($query) {
                $term = '%' . addcslashes($this->saleSearch, '\\%_') . '%';
                $query->where('sale_number', 'ilike', $term)
                    ->orWhere('customer_name', 'ilike', $term)
                    ->orWhere('customer_phone', 'ilike', $term);
            })
            ->with(['items.product', 'soldBy'])
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($sale) {
                return [
                    'id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'customer_name' => $sale->customer_name,
                    'customer_phone' => $sale->customer_phone,
                    'total' => $sale->total ?? 0,
                    'created_at' => local_time($sale->sale_date)->format('M d, Y'),
                    'items_count' => $sale->items->count(),
                    'sold_by' => $sale->soldBy?->name ?? null,
                ];
            })
            ->toArray();

        $this->showSaleSearchDropdown = count($this->saleSearchResults) > 0;
    }

    public function loadTodaySales()
    {
        $this->loadSalesByPeriod('today');
    }

    public function loadSalesByPeriod(string $period): void
    {
        $this->salePeriod = $period;
        $this->saleSearch = '';
        $this->showSaleSearchDropdown = false;

        $query = Sale::where('shop_id', $this->shopId)->whereNull('voided_at');

        // Business-day bounds (Kigali), converted to UTC for the timestamp column
        $today = business_today();
        [$from, $to] = match ($period) {
            'yesterday'  => [$today->copy()->subDay(), $today->copy()],
            'this_week'  => [$today->copy()->startOfWeek(), $today->copy()->addDay()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->addDay()],
            default      => [$today->copy(), $today->copy()->addDay()],
        };
        $query->where('sale_date', '>=', $from->copy()->utc())->where('sale_date', '<', $to->copy()->utc());

        $this->saleSearchResults = $query
            ->with(['items.product', 'soldBy'])
            ->latest('sale_date')
            ->limit(30)
            ->get()
            ->map(fn($sale) => [
                'id'             => $sale->id,
                'sale_number'    => $sale->sale_number,
                'customer_name'  => $sale->customer_name,
                'customer_phone' => $sale->customer_phone,
                'total'          => $sale->total ?? 0,
                'created_at'     => local_time($sale->sale_date)->format('d M Y · g:i A'),
                'items_count'    => $sale->items->count(),
                'sold_by'        => $sale->soldBy?->name ?? null,
            ])
            ->toArray();

        $this->showQuickSales = true;
    }

    public function selectSale($saleId)
    {
        $sale = Sale::where('id', $saleId)
            ->where('shop_id', $this->shopId)
            ->whereNull('voided_at')
            ->first();

        if ($sale) {
            // Earlier returns (including ones waiting for the owner) already use up part of the sale
            $existingReturn = \App\Models\ReturnModel::where('sale_id', $saleId)->latest('id')->first();
            $this->existingReturnWarning = $existingReturn
                ? "This sale already has a return ({$existingReturn->return_number}). Only what has not been returned yet can be returned now."
                : null;

            // Check sale age against settings
            $saleAge = $sale->sale_date->diffInDays(now());
            $maxDays = app(\App\Services\SettingsService::class)->maxReturnDays();
            if ($maxDays > 0 && $saleAge > $maxDays) {
                $this->toast('error', "Returns cannot be processed for sales older than {$maxDays} days.");
                return;
            }
            $this->saleAgeWarning = $saleAge > 7;

            $this->linkedSaleId = $sale->id;
            $this->saleSearch = $sale->sale_number;
            $this->showSaleSearchDropdown = false;
            $this->saleSearchResults = [];
            $this->showQuickSales = false;

            // Refund back the way the customer paid
            $used = app(ReturnService::class)->methodsUsedOnSale($sale);
            $this->refundMethod = $used[0] ?? 'cash';

            // Pre-fill customer details
            $this->customerName = $sale->customer_name ?? '';
            $this->customerPhone = $sale->customer_phone ?? '';

            // Reset items when changing sale
            $this->items = [];

            // Move to step 2
            $this->currentStep = 2;
        } else {
            $this->toast('error', 'Sale not found or already voided.');
        }
    }

    public function changeSale()
    {
        $this->linkedSaleId = null;
        $this->saleSearch = '';
        $this->saleSearchResults = [];
        $this->showSaleSearchDropdown = false;
        $this->showQuickSales = false;
        $this->items = [];
        $this->saleAgeWarning = false;
        $this->existingReturnWarning = null;
        $this->currentStep = 1;
    }

    // --- Step 2: Select Items from Sale ---

    public function toggleItem($saleItemId)
    {
        if (!$this->linkedSaleId) return;

        // Check if already selected
        $existingIndex = collect($this->items)->search(function ($item) use ($saleItemId) {
            return ($item['original_sale_item_id'] ?? null) == $saleItemId;
        });

        if ($existingIndex !== false) {
            // Remove it
            unset($this->items[$existingIndex]);
            $this->items = array_values($this->items);
        } else {
            // Load sale fresh to get the item
            $sale = $this->getLinkedSale();
            if (!$sale) return;

            $saleItem = $sale->items->firstWhere('id', $saleItemId);
            if ($saleItem) {
                $product   = $saleItem->product;
                if ($saleItem->isSpecialSale()) {
                    $this->toast('error', "{$product->name} was a special sale (short box or damaged item at a reduced price). It is final and can't be returned.");
                    return;
                }
                $ipb       = max(1, (int) ($product->items_per_box ?? 1));
                $soldTotal = max(1, (int) $saleItem->quantity_sold);

                // Earlier returns (also ones the owner hasn't approved yet) use up part of the line
                $done      = app(ReturnService::class)->alreadyReturned([$saleItem->id])[$saleItem->id];
                $itemsSold = $soldTotal - $done['pieces'];     // pieces still returnable
                if ($itemsSold <= 0) {
                    $this->toast('error', "{$product->name} on this sale has already been returned in full.");
                    return;
                }
                $leftValue = max(0, (int) $saleItem->line_total - $done['refunded']);

                // Piece / box prices are only for the on-screen estimate: the server prices the refund itself
                $itemPrice = (int) round($leftValue / $itemsSold);
                $boxesSold = intdiv($itemsSold, $ipb);
                $boxPrice  = (int) round($leftValue * $ipb / $itemsSold);

                // Default: return the line the way it was sold, good condition
                $type = $saleItem->is_full_box && $boxesSold > 0 ? 'box' : 'item';
                $qty  = $type === 'box' ? $boxesSold : $itemsSold;
                $this->items[] = [
                    'original_sale_item_id'  => $saleItem->id,
                    'product_id'             => $saleItem->product_id,
                    'product_name'           => $product->name,
                    'is_full_box'            => (bool) $saleItem->is_full_box,
                    'items_per_box'          => $ipb,
                    'boxes_sold'             => $boxesSold,
                    'items_sold'             => $itemsSold,
                    'box_price'              => $boxPrice,
                    'item_price'             => $itemPrice,
                    'line_total'             => $leftValue,
                    'return_type'            => $type,
                    'condition'              => 'good',
                    'qty_returned'           => $qty,
                    'qty_damaged'            => 0,
                    'quantity_returned'      => $type === 'box' ? $qty * $ipb : $qty,
                    'quantity_damaged'       => 0,
                    'quantity_good'          => $type === 'box' ? $qty * $ipb : $qty,
                    'unit_price'             => $itemPrice,
                    'condition_notes'        => '',
                    'replacement_product_id' => null,
                ];
            }
        }
    }

    public function setReturnType(int $index, string $type): void
    {
        if (!isset($this->items[$index])) return;

        // A line with no whole box in it can only be returned by the piece
        if ($type === 'box' && (int) ($this->items[$index]['boxes_sold'] ?? 0) < 1) {
            return;
        }

        $this->items[$index]['return_type'] = $type;
        $defaultQty = $type === 'box'
            ? ($this->items[$index]['boxes_sold'] ?? 1)
            : ($this->items[$index]['items_sold'] ?? 1);

        $this->items[$index]['qty_returned'] = $defaultQty;
        $this->items[$index]['qty_damaged']  = 0;
        $this->syncQtyToItems($index);
    }

    public function setCondition(int $index, string $condition): void
    {
        if (!isset($this->items[$index])) return;

        $this->items[$index]['condition'] = $condition;

        // Auto-set damaged qty based on condition
        $qr = (int) ($this->items[$index]['qty_returned'] ?? 1);
        if ($condition === 'good') {
            $this->items[$index]['qty_damaged']   = 0;
            $this->items[$index]['condition_notes'] = '';
        } elseif ($condition === 'fully_damaged') {
            $this->items[$index]['qty_damaged'] = $qr;
        } elseif ($condition === 'partially_damaged') {
            // Keep existing qty_damaged if valid, otherwise default to 1
            $existing = (int) ($this->items[$index]['qty_damaged'] ?? 0);
            $this->items[$index]['qty_damaged'] = ($existing > 0 && $existing < $qr) ? $existing : 1;
        }

        $this->syncQtyToItems($index);
    }

    public function updateItemQuantity($index, $field, $value)
    {
        if (!isset($this->items[$index])) return;

        $this->items[$index][$field] = max(0, (int) $value);
        $this->syncQtyToItems($index);
    }

    public function updated(string $name): void
    {
        if (preg_match('/^items\.(\d+)\.(qty_returned|qty_damaged)$/', $name, $m)) {
            $this->syncQtyToItems((int) $m[1]);
        }
    }

    protected function syncQtyToItems(int $index): void
    {
        if (!isset($this->items[$index])) return;

        $type      = $this->items[$index]['return_type'] ?? 'box';
        $condition = $this->items[$index]['condition']   ?? 'good';
        $ipb       = max(1, (int) ($this->items[$index]['items_per_box'] ?? 1));
        $boxesSold = max(1, (int) ($this->items[$index]['boxes_sold'] ?? 1));
        $itemsSold = max(1, (int) ($this->items[$index]['items_sold'] ?? $ipb));
        if ($type === 'box' && (int) ($this->items[$index]['boxes_sold'] ?? 0) < 1) {
            $type = $this->items[$index]['return_type'] = 'item';
        }

        $maxQty = $type === 'box' ? $boxesSold : $itemsSold;
        $qr = max(1, min((int) ($this->items[$index]['qty_returned'] ?? 1), $maxQty));

        // Derive damaged qty from condition
        if ($condition === 'good') {
            $qd = 0;
        } elseif ($condition === 'fully_damaged') {
            $qd = $qr;
        } else { // partially_damaged
            $qd = max(1, min((int) ($this->items[$index]['qty_damaged'] ?? 1), $qr - 1));
        }

        $this->items[$index]['qty_returned'] = $qr;
        $this->items[$index]['qty_damaged']  = $qd;

        if ($type === 'box') {
            $this->items[$index]['quantity_returned'] = $qr * $ipb;
            $this->items[$index]['quantity_damaged']  = $qd * $ipb;
            $this->items[$index]['quantity_good']     = ($qr - $qd) * $ipb;
        } else {
            $this->items[$index]['quantity_returned'] = $qr;
            $this->items[$index]['quantity_damaged']  = $qd;
            $this->items[$index]['quantity_good']     = $qr - $qd;
        }
    }

    public function updateConditionNotes($index, $value)
    {
        if (isset($this->items[$index])) {
            $this->items[$index]['condition_notes'] = $value;
        }
    }

    public function isItemSelected($saleItemId): bool
    {
        return collect($this->items)->contains(function ($item) use ($saleItemId) {
            return ($item['original_sale_item_id'] ?? null) == $saleItemId;
        });
    }

    public function goToStep($step)
    {
        if ($step > 1 && !$this->linkedSaleId) {
            $this->toast('error', 'Please select a sale first.');
            return;
        }
        if ($step > 2 && count($this->items) === 0) {
            $this->toast('error', 'Please select at least one item to return.');
            return;
        }

        $this->currentStep = $step;
    }

    // --- Step 3: Confirm and Submit ---

    public function confirmSubmit()
    {
        $this->validate();
        $this->showConfirmation = true;
    }

    public function cancelSubmit()
    {
        $this->showConfirmation = false;
    }

    public function previewReceipt()
    {
        $this->validate();
        $this->showReceiptPreview = true;
    }

    public function closeReceiptPreview()
    {
        $this->showReceiptPreview = false;
    }

    public function submitReturn()
    {
        $this->validate();

        $service = app(ReturnService::class);

        try {
            $return = $service->processReturn([
                'shop_id'        => $this->shopId,
                'sale_id'        => $this->linkedSaleId,
                'reason'         => $this->reason,
                'customer_name'  => $this->customerName,
                'customer_phone' => $this->customerPhone,
                'is_exchange'    => $this->isExchange,
                'refund_method'  => $this->isExchange ? null : $this->refundMethod,
                'notes'          => $this->notes,
                // Only WHICH lines come back and how many: the server prices and checks everything
                'items'          => collect($this->items)->map(fn ($i) => [
                    'original_sale_item_id'  => $i['original_sale_item_id'] ?? null,
                    'mode'                   => $i['return_type'] ?? 'item',
                    'qty'                    => (int) ($i['qty_returned'] ?? 0),
                    'qty_damaged'            => (int) ($i['qty_damaged'] ?? 0),
                    'condition_notes'        => $i['condition_notes'] ?? null,
                    'replacement_product_id' => $this->isExchange ? ($i['replacement_product_id'] ?? null) : null,
                ])->all(),
            ], auth()->user());
        } catch (\DomainException $e) {
            $this->showConfirmation = false;
            $this->toast('error', $e->getMessage());
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->showConfirmation = false;
            $this->toast('error', 'The return could not be saved. Nothing was changed - please try again.');
            return;
        }

        session()->flash('success', $return->approved_at
            ? "Return {$return->return_number} processed and approved."
            : "Return {$return->return_number} sent to the owner for approval. Nothing is refunded or restocked until it is approved.");

        return redirect()->route('shop.returns.index');
    }

    /** Why this return will wait for the owner (same rules the server applies), or null. */
    public function getHoldNoticeProperty(): ?string
    {
        if (count($this->items) === 0) {
            return null;
        }
        $settings = app(\App\Services\SettingsService::class);
        $value    = $this->returnValue();

        if (! $settings->allowSellerReturns()) {
            return 'The owner approves every return before it is refunded or restocked.';
        }
        if ($value > $settings->returnApprovalThreshold()) {
            return 'Above the approval limit of ' . number_format($settings->returnApprovalThreshold()) . ' RWF: the owner must approve before anything is refunded or restocked.';
        }
        $sale = $this->getLinkedSale();
        if ($sale && ! $this->isExchange && $this->refundMethod !== 'credit_balance'
            && ! in_array($this->refundMethod, app(ReturnService::class)->methodsUsedOnSale($sale), true)) {
            return 'This refund method is not how the customer paid: the owner must approve it.';
        }

        return null;
    }

    /** Refund methods to offer: the ones the sale used first, then the shop's enabled ones. */
    public function getRefundMethodOptionsProperty(): array
    {
        $settings = app(\App\Services\SettingsService::class);
        $labels   = ['cash' => 'Cash', 'mobile_money' => 'MoMo', 'card' => 'Card', 'bank_transfer' => 'Bank transfer'];
        $sale     = $this->getLinkedSale();
        $used     = $sale ? app(ReturnService::class)->methodsUsedOnSale($sale) : [];

        $options = [];
        foreach ($labels as $key => $label) {
            $enabled = match ($key) {
                'card'          => $settings->allowCardPayment(),
                'bank_transfer' => $settings->allowBankTransferPayment(),
                default         => true,
            };
            if ($enabled || in_array($key, $used, true)) {
                $options[$key] = ['label' => $label, 'paid_with' => in_array($key, $used, true)];
            }
        }

        return $options;
    }

    /** Products the shop can hand over in an exchange (in stock, sold at this shop). */
    public function getReplacementOptionsProperty(): array
    {
        if (! $this->isExchange) {
            return [];
        }
        $shop = Shop::find($this->shopId);

        $rows = \Illuminate\Support\Facades\DB::table('boxes')
            ->join('products', 'products.id', '=', 'boxes.product_id')
            ->where('boxes.location_type', 'shop')->where('boxes.location_id', $this->shopId)
            ->whereIn('boxes.status', ['full', 'partial'])->where('boxes.items_remaining', '>', 0)
            ->where('products.is_active', true)
            ->groupBy('products.id', 'products.name', 'products.category_id')
            ->orderBy('products.name')
            ->selectRaw('products.id, products.name, products.category_id, SUM(boxes.items_remaining) as pieces')
            ->limit(400)->get();

        return $rows->filter(fn ($r) => ! $shop || $shop->sellsCategory($r->category_id ? (int) $r->category_id : null))
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'pieces' => (int) $r->pieces])
            ->values()->all();
    }

    protected function toast(string $type, string $message): void
    {
        $this->dispatch('notification', ['type' => $type, 'message' => $message]);
    }

    protected function returnValue(): int
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += self::itemRefund($item);
        }

        return $total;
    }

    /** What the customer gets back (an estimate: the server prices the real refund). */
    public function getEstimatedRefund(): int
    {
        if ($this->isExchange || count($this->items) === 0) {
            return 0;
        }

        return $this->returnValue();
    }

    /**
     * Value of the pieces of a line that come back: their share of what is left of
     * the line's price, so returning everything left refunds exactly the rest.
     */
    public static function itemRefund(array $item): int
    {
        $pieces = (int) ($item['quantity_returned'] ?? 0);
        $left   = (int) ($item['items_sold'] ?? 0);
        if ($left > 0 && isset($item['line_total'])) {
            return (int) round($item['line_total'] * min($pieces, $left) / $left);
        }

        return (int) ($item['item_price'] ?? 0) * $pieces;
    }

    public function getSaleAgeDays()
    {
        $sale = $this->getLinkedSale();
        return $sale ? $sale->sale_date->diffInDays(now()) : 0;
    }

    public function render()
    {
        // Load the linked sale fresh for the view (not stored as public property)
        $linkedSale = $this->getLinkedSale();

        return view('livewire.shop.returns.process-return', [
            'linkedSale' => $linkedSale,
            'saleAgeDays' => $this->getSaleAgeDays(),
            'returnReasons' => ReturnReason::cases(),
            'totalItems' => count($this->items),
            'totalQuantity' => array_sum(array_column($this->items, 'quantity_returned')),
            'totalDamaged' => array_sum(array_column($this->items, 'quantity_damaged')),
            'totalGood' => array_sum(array_column($this->items, 'quantity_good')),
            'estimatedRefund' => $this->getEstimatedRefund(),
            'returnedMap' => $linkedSale ? app(ReturnService::class)->alreadyReturned($linkedSale->items->pluck('id')) : [],
        ]);
    }
}
