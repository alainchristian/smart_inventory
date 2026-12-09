<?php

namespace App\Livewire\Shop\Returns;

use App\Models\ReturnModel;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Locked;

class ReturnList extends Component
{
    use WithPagination;
    use \App\Livewire\Concerns\RequiresOpenSession;

    #[Locked]
    public $shopId;
    public $shopName;
    #[Locked]
    public $isOwner = false;

    // Filters
    public $statusFilter = 'all'; // all, pending, approved
    public $typeFilter = 'all'; // all, refund, exchange
    public $shopFilter = 'all'; // all, or specific shop_id (owner only)
    public $dateFrom = '';
    public $dateTo = '';
    public $search = '';

    // Owner: reject with a reason
    public $rejectingId = null;

    /** Sale opened from a return's "Sale" link (its details + that day's sales at the same shop). */
    public ?int $saleViewId = null;

    // Exchange waiting at the warehouse: change delivery, or give it at the shop instead
    public ?int $handoverId = null;
    public string $handoverMode = '';          // change | shop
    public string $hoMethod = 'pickup';
    public $hoTransporterId = '';
    public string $hoNotes = '';
    public string $hoReason = '';
    public $rejectReason = '';

    protected $queryString = [
        'statusFilter' => ['except' => 'all'],
        'typeFilter' => ['except' => 'all'],
        'shopFilter' => ['except' => 'all'],
        'dateFrom' => ['except' => ''],
        'dateTo' => ['except' => ''],
        'search' => ['except' => ''],
    ];

    public function mount()
    {
        $shopId = $this->shopId ?? auth()->user()->location_id;
        if (!$this->checkSession($shopId)) {
            return;
        }

        $user = auth()->user();

        // Check authorization
        if (!$user->isShopManager() && !$user->isOwner()) {
            abort(403, 'Only shop managers and owners can access returns.');
        }

        // Owner sees all shops, shop manager sees only their shop
        $this->isOwner = $user->isOwner();

        if ($this->isOwner) {
            $this->shopId = null; // Owner sees all shops
            $this->shopName = 'All Shops';
        } else {
            $this->shopId = $user->location_id;
            $shop = Shop::find($this->shopId);
            $this->shopName = $shop->name ?? 'Unknown Shop';
        }

        // Default date range: today, like every other money page (widen it with the filters)
        if (empty($this->dateFrom)) {
            $this->dateFrom = business_today()->format('Y-m-d');
        }
        if (empty($this->dateTo)) {
            $this->dateTo = business_today()->format('Y-m-d');
        }

        // Auto-filter pending approval if coming from alert
        if (request()->has('pending_approval') && request()->get('pending_approval') == '1') {
            $this->statusFilter = 'pending';
        }
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function updatingTypeFilter()
    {
        $this->resetPage();
    }

    public function updatingDateFrom()
    {
        $this->resetPage();
    }

    public function updatingDateTo()
    {
        $this->resetPage();
    }

    public function updatingShopFilter()
    {
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->statusFilter = 'all';
        $this->typeFilter = 'all';
        $this->shopFilter = 'all';
        $this->dateFrom = business_today()->format('Y-m-d');
        $this->dateTo = business_today()->format('Y-m-d');
        $this->search = '';
        $this->resetPage();
    }

    /** Business-day (Kigali) range as UTC instants, for the timestamp column. */
    private function applyDates($query)
    {
        $tz = config('tenant.timezone');
        if ($this->dateFrom) {
            $query->where('processed_at', '>=', \Illuminate\Support\Carbon::parse($this->dateFrom, $tz)->startOfDay()->utc());
        }
        if ($this->dateTo) {
            $query->where('processed_at', '<', \Illuminate\Support\Carbon::parse($this->dateTo, $tz)->addDay()->startOfDay()->utc());
        }

        return $query;
    }

    private function toast(string $type, string $message): void
    {
        $this->dispatch('notification', ['type' => $type, 'message' => $message]);
    }

    public function approveReturn(int $returnId): void
    {
        $user = auth()->user();

        if (! $user->isOwner()) {
            abort(403);
        }

        $return = ReturnModel::findOrFail($returnId);

        try {
            app(\App\Services\Returns\ReturnService::class)->approveReturn($return, $user);

            $this->toast('success', 'Return ' . $return->return_number . ' approved.');
        } catch (\Exception $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    /** The shop processes its held return itself once the owner's settings no longer require approval. */
    public function proceedHeld(int $returnId): void
    {
        $return = ReturnModel::findOrFail($returnId);   // the service checks it is this shop's
        try {
            app(\App\Services\Returns\ReturnService::class)->proceedHeld($return, auth()->user());
            $this->toast('success', "Return {$return->return_number} processed.");
        } catch (\Exception $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    public function openReject(int $returnId): void
    {
        if (! auth()->user()->isOwner()) {
            abort(403);
        }
        $this->rejectingId  = $returnId;
        $this->rejectReason = '';
        $this->resetErrorBag();
    }

    /** Which sales this screen may show: the manager's own shop only; the owner sees every shop. */
    private function visibleSales()
    {
        return \App\Models\Sale::query()
            ->when(! $this->isOwner, fn ($q) => $q->where('shop_id', $this->shopId));
    }

    public function openSale(int $saleId): void
    {
        abort_unless($this->visibleSales()->whereKey($saleId)->exists(), 403);
        $this->saleViewId = $saleId;
    }

    public function closeSale(): void
    {
        $this->saleViewId = null;
    }

    public function cancelReject(): void
    {
        $this->rejectingId = null;
        $this->rejectReason = '';
    }

    public function confirmReject(): void
    {
        $user = auth()->user();
        if (! $user->isOwner()) {
            abort(403);
        }

        $this->validate(['rejectReason' => 'required|string|min:3|max:500'], [
            'rejectReason.required' => 'Give a reason so the shop knows why.',
            'rejectReason.min'      => 'Give a reason so the shop knows why.',
        ]);

        $return = ReturnModel::find($this->rejectingId);
        if (! $return) {
            $this->toast('error', 'This return no longer exists.');
            $this->cancelReject();
            return;
        }

        try {
            app(\App\Services\Returns\ReturnService::class)->rejectReturn($return, $user, $this->rejectReason);
            $this->toast('success', 'Return ' . $return->return_number . ' rejected. Nothing was refunded or restocked.');
            $this->cancelReject();
        } catch (\DomainException $e) {
            $this->addError('rejectReason', $e->getMessage());
        }
    }

    /** A waiting exchange this user may change (own shop, or the owner). */
    private function waitingExchange(int $id): ?ReturnModel
    {
        return ReturnModel::where('fulfillment_status', 'pending')
            ->when(! $this->isOwner, fn ($q) => $q->where('shop_id', $this->shopId))
            ->find($id);
    }

    public function openHandover(int $returnId, string $mode): void
    {
        $return = $this->waitingExchange($returnId);
        if (! $return) {
            $this->toast('error', 'This replacement is no longer waiting at the warehouse.');
            return;
        }
        $this->handoverId      = $return->id;
        $this->handoverMode    = $mode === 'shop' ? 'shop' : 'change';
        $this->hoMethod        = $return->fulfillment_method ?? 'pickup';
        $this->hoTransporterId = (string) ($return->fulfillment_transporter_id ?? '');
        $this->hoNotes         = (string) ($return->fulfillment_notes ?? '');
        $this->hoReason        = '';
        $this->resetErrorBag();
    }

    public function closeHandover(): void
    {
        $this->handoverId = null;
        $this->handoverMode = '';
        $this->resetErrorBag();
    }

    public function saveHandover(): void
    {
        $return = $this->handoverId ? $this->waitingExchange($this->handoverId) : null;
        if (! $return) {
            $this->toast('error', 'This replacement is no longer waiting at the warehouse.');
            $this->closeHandover();
            return;
        }
        $service = app(\App\Services\Returns\ReturnService::class);

        try {
            if ($this->handoverMode === 'shop') {
                $service->moveReplacementToShop($return, auth()->user(), $this->hoReason);
                $this->toast('success', "{$return->return_number}: the replacement is given at the shop. The warehouse got its stock back.");
            } else {
                $service->changeHandover($return, auth()->user(), $this->hoMethod,
                    $this->hoTransporterId !== '' ? (int) $this->hoTransporterId : null, $this->hoNotes);
                $this->toast('success', "{$return->return_number}: delivery changed. The pickup code stays the same.");
            }
            $this->closeHandover();
        } catch (\DomainException $e) {
            $this->addError('handover', $e->getMessage());
        }
    }

    protected function getKpiStats(): array
    {
        $baseQuery = ReturnModel::query();

        // Apply shop filter
        if ($this->isOwner) {
            // Owner view: Apply shop filter if set
            if ($this->shopFilter !== 'all') {
                $baseQuery->where('shop_id', $this->shopFilter);
            }
            // Otherwise show all shops
        } else {
            // Shop manager view: Only their shop
            $baseQuery->where('shop_id', $this->shopId);
        }

        $this->applyDates($baseQuery);

        // Every card and footer figure in one pass over the filtered returns
        $pending = 'approved_at IS NULL AND approved_by IS NULL';
        // A refund = one that really happened (same rule as RefundFigures): not an exchange, effects applied, money > 0.
        // Held returns have refund_amount 0 until approved, so they are never in the money or the count.
        $real = 'NOT is_exchange AND effects_applied_at IS NOT NULL AND refund_amount > 0';
        $c = (clone $baseQuery)->toBase()->selectRaw("
                COUNT(*)                                                               AS total_returns,
                COUNT(*) FILTER (WHERE approved_at IS NULL)                            AS pending_count,
                COUNT(*) FILTER (WHERE {$pending})                                     AS pending_approval,
                COALESCE(SUM(refund_amount) FILTER (WHERE {$real}), 0)                 AS total_refunds,
                COUNT(*) FILTER (WHERE {$real})                                        AS refund_count,
                COALESCE(MAX(refund_amount) FILTER (WHERE {$real}), 0)                 AS largest_refund,
                COALESCE(SUM(refund_amount) FILTER (WHERE {$real} AND refund_method = 'cash'), 0)           AS refunds_cash,
                COALESCE(SUM(refund_amount) FILTER (WHERE {$real} AND refund_method = 'credit_balance'), 0) AS refunds_credit,
                COUNT(*) FILTER (WHERE refund_method = 'credit_balance' AND NOT is_exchange) AS reduced_debt_count,
                COUNT(*) FILTER (WHERE is_exchange)                                    AS exchange_count,
                COUNT(*) FILTER (WHERE is_exchange AND {$pending})                     AS exchange_pending,
                COALESCE(SUM(COALESCE(requested_refund, refund_amount)) FILTER (WHERE NOT is_exchange AND {$pending}), 0) AS pending_refund_value,
                MIN(processed_at) FILTER (WHERE {$pending})                            AS oldest_pending_at
            ")->first();

        $stats = collect((array) $c)->except('oldest_pending_at')->map(fn ($v) => (int) $v)->all();
        $stats['approved_count']     = $stats['total_returns'] - $stats['pending_approval'];
        $stats['exchange_approved']  = $stats['exchange_count'] - $stats['exchange_pending'];
        $stats['refunds_other']      = $stats['total_refunds'] - $stats['refunds_cash'] - $stats['refunds_credit'];
        $stats['avg_refund']         = $stats['refund_count'] > 0 ? intdiv($stats['total_refunds'], $stats['refund_count']) : 0;
        $stats['oldest_pending']     = $c->oldest_pending_at ? local_time($c->oldest_pending_at)->diffForHumans(short: true) : null;
        $stats['items_exchanged']    = (int) DB::table('return_items')
            ->whereIn('return_id', (clone $baseQuery)->exchanges()->select('id'))
            ->sum('quantity_returned');

        return $stats;
    }

    public function render()
    {
        $query = ReturnModel::query()
            ->with(['processedBy', 'approvedBy', 'rejectedBy', 'items.product', 'sale', 'shop', 'fulfillmentTransporter'])
            ->latest('processed_at');

        // Apply shop filter
        if ($this->isOwner) {
            // Owner view: Apply shop filter if set
            if ($this->shopFilter !== 'all') {
                $query->where('shop_id', $this->shopFilter);
            }
            // Otherwise show all shops
        } else {
            // Shop manager view: Only their shop
            $query->where('shop_id', $this->shopId);
        }

        // Apply status filter
        if ($this->statusFilter === 'rejected') {
            $query->onlyTrashed()->whereNotNull('rejected_at');
        } elseif ($this->statusFilter === 'pending_approval' || $this->statusFilter === 'pending') {
            $query->whereNull('approved_at')->whereNull('approved_by');
        } elseif ($this->statusFilter === 'approved') {
            $query->approved();
        }

        // Apply type filter
        if ($this->typeFilter === 'refund') {
            $query->refunds();
        } elseif ($this->typeFilter === 'exchange') {
            $query->exchanges();
        }

        $this->applyDates($query);

        // Apply search
        if ($this->search) {
            $term = '%' . addcslashes($this->search, '\\%_') . '%';
            $query->where(function ($q) use ($term) {
                $q->where('return_number', 'ilike', $term)
                  ->orWhereHas('sale', fn ($s) => $s->where('sale_number', 'ilike', $term))
                  ->orWhere('customer_name', 'ilike', $term)
                  ->orWhere('customer_phone', 'ilike', $term);
            });
        }

        $returns = $query->paginate(20);

        // Get shops list for owner filter
        $shops = $this->isOwner ? Shop::orderBy('name')->get() : collect();

        // The sale opened from a return, and every sale the same shop made that business day
        $saleView = $daySales = null;
        $saleReturns = collect();
        $dayRefunds  = [];
        if ($this->saleViewId) {
            $saleView = $this->visibleSales()->with(['items.product', 'payments', 'soldBy', 'shop'])->find($this->saleViewId);
            if ($saleView) {
                $dayStart = local_time($saleView->sale_date)->startOfDay()->utc();
                $daySales = \App\Models\Sale::where('shop_id', $saleView->shop_id)->whereNull('voided_at')
                    ->whereBetween('sale_date', [$dayStart, $dayStart->copy()->addDay()])
                    ->orderBy('sale_date')->limit(100)->get(['id', 'sale_number', 'sale_date', 'total', 'customer_name']);
                $dayRefunds  = app(\App\Services\Returns\RefundFigures::class)->forSales($daySales->pluck('id')->all());
                $saleReturns = ReturnModel::where('sale_id', $saleView->id)->with('items.product')->orderBy('processed_at')->get();
            }
        }

        return view('livewire.shop.returns.return-list', [
            'saleView' => $saleView, 'daySales' => $daySales, 'dayRefunds' => $dayRefunds, 'saleReturns' => $saleReturns,
            'returns' => $returns,
            'kpiStats' => $this->getKpiStats(),
            'shops' => $shops,
            'handoverReturn' => $this->handoverId ? ReturnModel::find($this->handoverId) : null,
            'transporters' => $this->handoverMode === 'change' ? \App\Models\Transporter::active()->orderBy('name')->get(['id', 'name', 'company_name']) : collect(),
        ]);
    }
}
