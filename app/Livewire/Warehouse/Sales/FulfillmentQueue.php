<?php

namespace App\Livewire\Warehouse\Sales;

use App\Models\ActivityLog;
use App\Models\ReturnModel;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\SettingsService;
use Livewire\Component;
use Livewire\Attributes\Locked;

class FulfillmentQueue extends Component
{
    #[Locked]
    public int $warehouseId;
    public string $warehouseName = '';
    public string $dispatchMethod = 'queue';
    // Business setting — signature pad shown/required only when on
    public bool $requireSignature = true;
    // Which section tab is showing — 'pending' (scan/queue UI) or 'history'.
    // Unrelated to $dispatchMethod (the business setting for HOW pending
    // orders are found); this is purely which of the two tabs is visible.
    public string $activeTab = 'pending';
    public ?int $expandedHistoryId = null;

    // Confirm state
    public ?int $confirmingFulfillmentId = null;
    public string $recipientName = '';
    public ?string $signatureData = null;
    // Which UI surfaced the order being confirmed ('queue' or 'scan') — carried
    // into the ActivityLog detail string purely for audit traceability.
    public string $fulfillmentSource = 'scan';

    // Exchange replacements handed over from this warehouse (see ReturnService)
    public ?int $confirmingExchangeId = null;
    public string $exchangeRecipient = '';
    public string $exchangeSignature = '';

    // Primary lookup: scan (or manually type) the receipt/sale number
    public string $receiptCode = '';
    public ?string $scannedCode = null;

    // Secondary fallback: search by customer name or phone
    public bool $showCustomerSearch = false;
    public string $customerSearch = '';

    // Queue (list) mode — browsable pending orders
    public string $queueDateFilter = 'all';
    public string $queueCustomerSearch = '';

    // Dispatch History filters (shared by both dispatch methods)
    public string $historyDateFilter = 'all';
    public string $historyCustomerSearch = '';

    public function mount(): void
    {
        $user = auth()->user();

        if ($user->isOwner()) {
            $warehouse = Warehouse::first();
        } else {
            $warehouse = Warehouse::find($user->location_id);
        }

        if (!$warehouse) {
            abort(403, 'No warehouse assigned.');
        }

        $this->warehouseId   = $warehouse->id;
        $this->warehouseName = $warehouse->name;
        $this->dispatchMethod = app(SettingsService::class)->fulfillmentDispatchMethod();
        $this->requireSignature = app(SettingsService::class)->fulfillmentRequireSignature();
    }

    /**
     * Shared period-filter resolver for both the pending queue (sale_date)
     * and dispatch history (fulfillment_confirmed_at) filters. Same preset
     * shape as SalesIndex::getDateRange().
     */
    protected function resolveDateRange(string $filter): array
    {
        $now = business_now();

        return match ($filter) {
            'today'      => [$now->copy()->startOfDay()->utc(),               $now->copy()->endOfDay()->utc()],
            'yesterday'  => [$now->copy()->subDay()->startOfDay()->utc(),     $now->copy()->subDay()->endOfDay()->utc()],
            'this_week'  => [$now->copy()->startOfWeek()->utc(),              $now->copy()->endOfDay()->utc()],
            'this_month' => [$now->copy()->startOfMonth()->utc(),             $now->copy()->endOfDay()->utc()],
            'last_30'    => [$now->copy()->subDays(29)->startOfDay()->utc(),  $now->copy()->endOfDay()->utc()],
            default      => [null, null],
        };
    }

    public function getPendingSalesProperty(): \Illuminate\Database\Eloquent\Collection
    {
        [$from, $to] = $this->resolveDateRange($this->queueDateFilter);
        $term = trim($this->queueCustomerSearch);

        return Sale::warehouseDirect()
            ->pendingFulfillment()
            ->where('source_warehouse_id', $this->warehouseId)
            ->when($from && $to, fn ($q) => $q->dateRange($from, $to))
            ->when($term !== '', fn ($q) => $q->where(function ($q2) use ($term) {
                $like = '%' . $term . '%';
                $q2->where('customer_name', 'ilike', $like)
                   ->orWhere('customer_phone', 'ilike', $like);
            }))
            ->with(['items.box', 'items.product', 'shop', 'fulfillmentTransporter', 'payments'])
            ->orderByDesc('sale_date')
            ->get();
    }

    /** Exchange replacements waiting at this warehouse (oldest first). */
    public function getPendingExchangesProperty(): \Illuminate\Database\Eloquent\Collection
    {
        $term = trim($this->queueCustomerSearch);

        return ReturnModel::where('replacement_warehouse_id', $this->warehouseId)
            ->where('fulfillment_status', 'pending')
            ->when($term !== '', fn ($q) => $q->where(fn ($q2) => $q2
                ->where('customer_name', 'ilike', '%' . $term . '%')
                ->orWhere('customer_phone', 'ilike', '%' . $term . '%')))
            ->with(['items.replacementProduct', 'shop', 'fulfillmentTransporter'])
            ->orderBy('approved_at')
            ->get();
    }

    /** Exchanges this warehouse handed over, for the history tab. */
    public function getHandedExchangesProperty(): \Illuminate\Database\Eloquent\Collection
    {
        [$from, $to] = $this->resolveDateRange($this->historyDateFilter);
        $term = trim($this->historyCustomerSearch);

        return ReturnModel::where('replacement_warehouse_id', $this->warehouseId)
            ->where('fulfillment_status', 'fulfilled')
            ->when($from && $to, fn ($q) => $q->whereBetween('fulfillment_confirmed_at', [$from, $to]))
            ->when($term !== '', fn ($q) => $q->where(fn ($q2) => $q2
                ->where('customer_name', 'ilike', '%' . $term . '%')
                ->orWhere('customer_phone', 'ilike', '%' . $term . '%')))
            ->with(['items.replacementProduct', 'shop', 'fulfillmentTransporter', 'fulfillmentConfirmedBy'])
            ->latest('fulfillment_confirmed_at')
            ->limit(50)
            ->get();
    }

    /** What to pick for an exchange: "2 boxes" / "5 items" per replacement product. */
    public static function exchangePackList(ReturnModel $return): \Illuminate\Support\Collection
    {
        return $return->items->filter(fn ($i) => $i->is_replacement && $i->replacementProduct)
            ->map(fn ($i) => [
                'name' => $i->replacementProduct->name,
                'sku'  => $i->replacementProduct->sku,
                'qty'  => $i->replacement_boxes
                    ? self::packLabel((int) $i->replacement_boxes, 0)
                    : self::packLabel(0, $i->replacementPieces()),
            ])->values();
    }

    /** The exchange matching the last scanned/typed code at this warehouse, any status. */
    public function getScannedExchangeProperty(): ?ReturnModel
    {
        if (! $this->scannedCode) {
            return null;
        }

        // Rejected returns included, so their code says "rejected", not "not found"
        return ReturnModel::withTrashed()->where('replacement_warehouse_id', $this->warehouseId)
            ->where('fulfillment_pickup_code', $this->scannedCode)
            ->with(['items.replacementProduct', 'shop', 'fulfillmentTransporter', 'fulfillmentConfirmedBy'])
            ->first();
    }

    public function requestExchangeHandover(int $returnId): void
    {
        if (! auth()->user()->isOwner() && ! auth()->user()->isWarehouseManager()) {
            $this->dispatch('notification', ['type' => 'error', 'message' => 'You are not authorized to hand over replacements.']);
            return;
        }
        $this->resetErrorBag();
        $this->confirmingExchangeId = $returnId;
        $this->exchangeRecipient = '';
        $this->exchangeSignature = '';
    }

    public function cancelExchangeHandover(): void
    {
        $this->confirmingExchangeId = null;
        $this->exchangeRecipient = '';
        $this->exchangeSignature = '';
        $this->resetErrorBag();
    }

    public function handOverExchange(): void
    {
        $return = ReturnModel::where('replacement_warehouse_id', $this->warehouseId)->find($this->confirmingExchangeId);
        if (! $return) {
            $this->cancelExchangeHandover();
            return;
        }
        $this->validate(['exchangeRecipient' => 'required|string|max:255'], ['exchangeRecipient.required' => 'Enter who is taking the replacement.']);

        try {
            app(\App\Services\Returns\ReturnService::class)
                ->handOverReplacement($return, auth()->user(), $this->exchangeRecipient, $this->exchangeSignature ?: null);
        } catch (\DomainException $e) {
            $this->addError(str_contains($e->getMessage(), 'signature') ? 'exchangeSignature' : 'exchangeRecipient', $e->getMessage());
            return;
        }

        $name = trim($this->exchangeRecipient);
        $this->cancelExchangeHandover();
        $this->dispatch('notification', ['type' => 'success', 'message' => "Replacement for {$return->return_number} handed to {$name}."]);
    }

    public function getFulfilledHistoryProperty(): \Illuminate\Database\Eloquent\Collection
    {
        [$from, $to] = $this->resolveDateRange($this->historyDateFilter);
        $term = trim($this->historyCustomerSearch);

        return Sale::warehouseDirect()
            ->where('source_warehouse_id', $this->warehouseId)
            ->where('fulfillment_status', 'fulfilled')
            ->when($from && $to, fn ($q) => $q->whereBetween('fulfillment_confirmed_at', [$from, $to]))
            ->when($term !== '', fn ($q) => $q->where(function ($q2) use ($term) {
                $like = '%' . $term . '%';
                $q2->where('customer_name', 'ilike', $like)
                   ->orWhere('customer_phone', 'ilike', $like);
            }))
            ->with(['items.box', 'items.product', 'shop', 'fulfillmentTransporter', 'fulfillmentConfirmedBy', 'payments', 'soldBy'])
            ->latest('fulfillment_confirmed_at')
            ->limit(100)
            ->get();
    }

    /**
     * The sale matching the last scanned/typed receipt code, regardless of
     * its fulfillment status — a match that's already fulfilled or was
     * cancelled must still surface (with a clear status), not silently
     * disappear as "not found".
     */
    public function getScannedSaleProperty(): ?Sale
    {
        if (!$this->scannedCode) {
            return null;
        }

        return Sale::warehouseDirect()
            ->where('source_warehouse_id', $this->warehouseId)
            ->where('fulfillment_pickup_code', $this->scannedCode)
            ->with(['items.box', 'items.product', 'shop', 'fulfillmentTransporter', 'fulfillmentConfirmedBy', 'payments', 'soldBy'])
            ->first();
    }

    /**
     * Secondary fallback lookup: fuzzy match on customer name/phone only
     * (receipt number matching is the scan field's job). Same as above,
     * not restricted to pending — surfaces fulfilled/cancelled matches too.
     */
    public function getCustomerSearchResultsProperty(): \Illuminate\Database\Eloquent\Collection
    {
        $term = trim($this->customerSearch);
        if ($term === '') {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        $like = '%' . $term . '%';

        return Sale::warehouseDirect()
            ->where('source_warehouse_id', $this->warehouseId)
            ->where(function ($q) use ($like) {
                $q->where('customer_name', 'ilike', $like)
                  ->orWhere('customer_phone', 'ilike', $like);
            })
            ->with(['items.box', 'items.product', 'shop', 'fulfillmentTransporter', 'fulfillmentConfirmedBy', 'payments', 'soldBy'])
            ->latest('sale_date')
            ->limit(10)
            ->get();
    }

    public function scanReceipt(): void
    {
        // Normalize so dashes/spacing/case from a manual type-in (the
        // no-scanner fallback) still matches the raw stored code.
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $this->receiptCode));
        $this->receiptCode = '';

        if ($code === '') {
            return;
        }

        $this->scannedCode   = $code;
        $this->customerSearch = '';
    }

    public function clearScan(): void
    {
        $this->scannedCode = null;
    }

    public function toggleCustomerSearch(): void
    {
        $this->showCustomerSearch = !$this->showCustomerSearch;
        $this->customerSearch     = '';
        $this->scannedCode        = null;
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['pending', 'history'], true) ? $tab : 'pending';
    }

    public function toggleHistory(int $saleId): void
    {
        $this->expandedHistoryId = $this->expandedHistoryId === $saleId ? null : $saleId;
    }

    public function closeHistory(): void
    {
        $this->expandedHistoryId = null;
    }

    /**
     * Header KPIs — always over ALL pending orders for this warehouse
     * (never the filtered list), plus today's dispatches.
     */
    public function getStatsProperty(): array
    {
        $pending = Sale::warehouseDirect()
            ->pendingFulfillment()
            ->where('source_warehouse_id', $this->warehouseId)
            ->with('items.box')
            ->get(['id', 'sale_date', 'fulfillment_method']);

        $now     = now();
        $today   = Sale::warehouseDirect()
            ->where('source_warehouse_id', $this->warehouseId)
            ->where('fulfillment_status', 'fulfilled')
            ->whereBetween('fulfillment_confirmed_at', [business_now()->startOfDay()->utc(), business_now()->endOfDay()->utc()])
            ->with('items.box')
            ->get(['id', 'fulfillment_method']);

        // Exchange replacements count too: waiting since the return was approved
        $exPending = ReturnModel::where('replacement_warehouse_id', $this->warehouseId)->where('fulfillment_status', 'pending')
            ->with('items')->get(['id', 'approved_at', 'processed_at', 'fulfillment_method']);
        $exToday = ReturnModel::where('replacement_warehouse_id', $this->warehouseId)->where('fulfillment_status', 'fulfilled')
            ->whereBetween('fulfillment_confirmed_at', [business_now()->startOfDay()->utc(), business_now()->endOfDay()->utc()])
            ->with('items')->get(['id', 'fulfillment_method']);

        $exPack = fn ($r) => [
            (int) $r->items->where('is_replacement', true)->sum(fn ($i) => (int) $i->replacement_boxes),
            (int) $r->items->where('is_replacement', true)->filter(fn ($i) => ! $i->replacement_boxes)->sum(fn ($i) => $i->replacementPieces()),
        ];
        $waits = $pending->map(fn ($s) => $s->sale_date)
            ->concat($exPending->map(fn ($r) => $r->approved_at ?? $r->processed_at))->filter();
        $oldest = $waits->min();

        return [
            'pending'          => $pending->count() + $exPending->count(),
            'pending_exchanges'=> $exPending->count(),
            'pending_boxes'    => $pending->sum(fn ($s) => self::packTotals($s)[0]) + $exPending->sum(fn ($r) => $exPack($r)[0]),
            'pending_items'    => $pending->sum(fn ($s) => self::packTotals($s)[1]) + $exPending->sum(fn ($r) => $exPack($r)[1]),
            'oldest_minutes'   => $oldest ? (int) $oldest->diffInMinutes($now) : null,
            'over_2h'          => $waits->filter(fn ($d) => $d->diffInMinutes($now) >= 120)->count(),
            'over_30m'         => $waits->filter(fn ($d) => $d->diffInMinutes($now) >= 30)->count(),
            'pending_transport'=> $pending->where('fulfillment_method', 'transporter')->count() + $exPending->where('fulfillment_method', 'transporter')->count(),
            'today'            => $today->count() + $exToday->count(),
            'today_exchanges'  => $exToday->count(),
            'today_boxes'      => $today->sum(fn ($s) => self::packTotals($s)[0]) + $exToday->sum(fn ($r) => $exPack($r)[0]),
            'today_items'      => $today->sum(fn ($s) => self::packTotals($s)[1]) + $exToday->sum(fn ($r) => $exPack($r)[1]),
            'today_transport'  => $today->where('fulfillment_method', 'transporter')->count() + $exToday->where('fulfillment_method', 'transporter')->count(),
        ];
    }

    /**
     * Sale lines that physically leave this warehouse. A full-box line is one
     * sealed box; a loose-item line (is_full_box = false) is N items picked
     * from an opened box — ticked categories only, see IndividualItemSales.
     */
    public static function warehouseBoxes(Sale $sale): \Illuminate\Support\Collection
    {
        return $sale->items->filter(fn ($i) => $i->box?->location_type?->value === 'warehouse');
    }

    /** What to pick, per product: ['name','sku','boxes','items'] (items = loose). */
    public static function packList(Sale $sale): \Illuminate\Support\Collection
    {
        return self::warehouseBoxes($sale)
            ->groupBy(fn ($i) => $i->product_id)
            ->map(fn ($g) => [
                'name'  => $g->first()->product?->name ?? '—',
                'sku'   => $g->first()->product?->sku,
                'boxes' => $g->where('is_full_box', true)->count(),
                'items' => (int) $g->where('is_full_box', false)->sum('quantity_sold'),
            ])
            ->values();
    }

    /** [sealed boxes, loose items] leaving the warehouse for this sale. */
    public static function packTotals(Sale $sale): array
    {
        $lines = self::warehouseBoxes($sale);

        return [
            $lines->where('is_full_box', true)->count(),
            (int) $lines->where('is_full_box', false)->sum('quantity_sold'),
        ];
    }

    /** "2 boxes", "5 items", or "2 boxes + 5 items". */
    public static function packLabel(int $boxes, int $items): string
    {
        $parts = [];
        if ($boxes > 0) {
            $parts[] = $boxes . ' ' . ($boxes === 1 ? 'box' : 'boxes');
        }
        if ($items > 0) {
            $parts[] = $items . ' ' . ($items === 1 ? 'item' : 'items');
        }

        return $parts ? implode(' + ', $parts) : '0 boxes';
    }

    /** Per-product pick text, e.g. "×2" (boxes), "5 items", "×2 + 5 items". */
    public static function packQty(array $row): string
    {
        $parts = [];
        if ($row['boxes'] > 0) {
            $parts[] = '×' . $row['boxes'];
        }
        if ($row['items'] > 0) {
            $parts[] = $row['items'] . ' ' . ($row['items'] === 1 ? 'item' : 'items');
        }

        return implode(' + ', $parts);
    }


    public function requestFulfillment(int $saleId, string $source = 'scan'): void
    {
        if (! auth()->user()->isOwner() && ! auth()->user()->isWarehouseManager()) {
            $this->dispatch('notification', ['type' => 'error', 'message' => 'You are not authorized to confirm fulfillment.']);
            return;
        }

        $this->resetErrorBag();
        $this->confirmingFulfillmentId = $saleId;
        $this->fulfillmentSource = in_array($source, ['queue', 'scan'], true) ? $source : 'scan';
        $this->recipientName = '';
        $this->signatureData = null;
    }

    public function cancelFulfillment(): void
    {
        $this->confirmingFulfillmentId = null;
        $this->fulfillmentSource = 'scan';
        $this->recipientName = '';
        $this->signatureData = null;
    }

    public function markFulfilled(int $saleId): void
    {
        if (! auth()->user()->isOwner() && ! auth()->user()->isWarehouseManager()) {
            $this->dispatch('notification', ['type' => 'error', 'message' => 'You are not authorized to confirm fulfillment.']);
            return;
        }

        $sale = Sale::warehouseDirect()
            ->pendingFulfillment()
            ->where('source_warehouse_id', $this->warehouseId)
            ->findOrFail($saleId);

        // Re-read the setting server-side so a stale page can't skip a now-required signature
        $requireSignature = app(SettingsService::class)->fulfillmentRequireSignature();

        $this->validate([
            'recipientName' => 'required|string|max:255',
            'signatureData' => $requireSignature ? 'required|string' : 'nullable|string',
        ], [
            'recipientName.required' => 'Enter who is picking this up before confirming.',
            'signatureData.required' => 'Please capture a signature before confirming.',
        ]);
        $recipientName = trim($this->recipientName);
        $signature     = $this->signatureData ?: null;

        $sale->update([
            'fulfillment_status'         => 'fulfilled',
            'fulfillment_recipient_name' => $recipientName,
            'fulfillment_signature'      => $signature,
            'fulfillment_confirmed_at'   => now(),
            'fulfillment_confirmed_by'   => auth()->id(),
        ]);

        $viaLabel = $this->fulfillmentSource === 'queue' ? ' (via queue)' : ' (via scan)';

        ActivityLog::create([
            'user_id'           => auth()->id(),
            'user_name'         => auth()->user()?->name,
            'action'            => 'fulfillment_confirmed',
            'entity_type'       => 'Sale',
            'entity_id'         => $sale->id,
            'entity_identifier' => $sale->sale_number,
            'details'           => [
                'warehouse_id'   => $this->warehouseId,
                'warehouse_name' => $this->warehouseName,
                'recipient'      => $recipientName ?: null,
                'via'            => $this->fulfillmentSource === 'queue' ? 'queue' : 'scan',
                'signed'         => (bool) $signature,
                'total'          => $sale->total,
            ],
        ]);

        $this->confirmingFulfillmentId = null;
        $this->fulfillmentSource = 'scan';
        $this->recipientName = '';
        $this->signatureData = null;

        $this->dispatch('notification', ['type' => 'success', 'message' => "{$sale->sale_number} dispatched — handed to {$recipientName}."]);
    }

    public function render()
    {
        $confirmingSale = $this->confirmingFulfillmentId
            ? Sale::warehouseDirect()
                ->pendingFulfillment()
                ->where('source_warehouse_id', $this->warehouseId)
                ->with(['items.box', 'items.product', 'shop', 'fulfillmentTransporter', 'payments'])
                ->find($this->confirmingFulfillmentId)
            : null;

        $historySale = $this->expandedHistoryId
            ? Sale::warehouseDirect()
                ->where('source_warehouse_id', $this->warehouseId)
                ->where('fulfillment_status', 'fulfilled')
                ->with(['items.box', 'items.product', 'shop', 'fulfillmentTransporter', 'fulfillmentConfirmedBy', 'payments', 'soldBy'])
                ->find($this->expandedHistoryId)
            : null;

        $confirmingExchange = $this->confirmingExchangeId
            ? ReturnModel::where('replacement_warehouse_id', $this->warehouseId)->where('fulfillment_status', 'pending')
                ->with(['items.replacementProduct', 'shop', 'fulfillmentTransporter'])->find($this->confirmingExchangeId)
            : null;

        return view('livewire.warehouse.sales.fulfillment-queue', [
            'pendingExchanges'      => $this->activeTab === 'pending' ? $this->pendingExchanges : collect(),
            'handedExchanges'       => $this->activeTab === 'history' ? $this->handedExchanges : collect(),
            'scannedExchange'       => $this->scannedExchange,
            'confirmingExchange'    => $confirmingExchange,
            'stats'                 => $this->stats,
            'confirmingSale'        => $confirmingSale,
            'historySale'           => $historySale,
            'fulfilledHistory'      => $this->activeTab === 'history' ? $this->fulfilledHistory : collect(),
            'scannedSale'           => $this->scannedSale,
            'customerSearchResults' => $this->customerSearchResults,
            'pendingSales'          => $this->dispatchMethod === 'queue' ? $this->pendingSales : null,
        ]);
    }
}
