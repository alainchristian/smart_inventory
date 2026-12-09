<?php

namespace App\Livewire\Shop\Sales;

use App\Models\Sale;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Locked;

class SalesIndex extends Component
{
    #[Locked]
    public int    $shopId;
    public string $search         = '';
    public string $dateFilter     = 'today';
    public string $paymentFilter  = 'all';
    public string $sortBy         = 'sale_date';
    public string $sortDir        = 'desc';
    public ?int   $expandedId     = null;
    public int    $perPage        = 20;
    public bool   $hasMore        = false;

    protected $queryString = [
        'search'        => ['except' => ''],
        'dateFilter'    => ['except' => 'today'],
        'paymentFilter' => ['except' => 'all'],
    ];

    public function mount(): void
    {
        $user = auth()->user();
        $this->shopId = $user->isShopManager()
            ? $user->location_id
            : (request()->get('shop_id') ?? session('selected_shop_id') ?? Shop::first()?->id);
    }

    // Reset to first page whenever filters change
    public function updatingSearch(): void        { $this->perPage = 20; }
    public function updatingDateFilter(): void    { $this->perPage = 20; }
    public function updatingPaymentFilter(): void { $this->perPage = 20; }

    public function sort(string $col): void
    {
        $this->sortDir = $this->sortBy === $col
            ? ($this->sortDir === 'asc' ? 'desc' : 'asc')
            : 'desc';
        $this->sortBy  = $col;
        $this->perPage = 20;
    }

    public function toggleExpand(int $id): void
    {
        $this->expandedId = $this->expandedId === $id ? null : $id;
    }

    public function loadMore(): void
    {
        if ($this->hasMore) {
            $this->perPage += 20;
        }
    }

    protected function getDateRange(): array
    {
        $now = business_now();

        return match ($this->dateFilter) {
            'today'      => [$now->copy()->startOfDay()->utc(),           $now->copy()->endOfDay()->utc()],
            'yesterday'  => [$now->copy()->subDay()->startOfDay()->utc(), $now->copy()->subDay()->endOfDay()->utc()],
            'this_week'  => [$now->copy()->startOfWeek()->utc(),          $now->copy()->endOfDay()->utc()],
            'this_month' => [$now->copy()->startOfMonth()->utc(),         $now->copy()->endOfDay()->utc()],
            'last_30'    => [$now->copy()->subDays(29)->startOfDay()->utc(), $now->copy()->endOfDay()->utc()],
            default      => [null, null],
        };
    }

    // Apply payment/voided filter to any query
    protected function applyPaymentFilter($query)
    {
        if ($this->paymentFilter === 'voided') {
            return $query->whereNotNull('voided_at');
        }
        // Credit is stored as has_credit=true, not as payment_method='credit'
        if ($this->paymentFilter === 'credit') {
            return $query->whereNull('voided_at')->where('has_credit', true);
        }
        if ($this->paymentFilter !== 'all') {
            return $query->whereNull('voided_at')
                         ->where('payment_method', $this->paymentFilter);
        }
        return $query->whereNull('voided_at');
    }

    public function render()
    {
        [$from, $to] = $this->getDateRange();

        // ── Main table query — search takes priority over filters ──
        // While searching, the date and payment/voided filters are skipped
        // entirely so a match is never hidden by whatever filter happens to
        // be selected. Filters only apply once the search box is empty.
        $query = Sale::with(['soldBy', 'items', 'payments', 'customer'])
            ->where('shop_id', $this->shopId);

        if ($this->search !== '') {
            $s = $this->search;
            $query->where(fn($q) => $q
                ->where('sale_number',   'ilike', "%{$s}%")
                ->orWhere('customer_name',  'ilike', "%{$s}%")
                ->orWhere('customer_phone', 'ilike', "%{$s}%")
            );
        } else {
            if ($from && $to) {
                $query->whereBetween('sale_date', [$from, $to]);
            }
            $this->applyPaymentFilter($query);
        }

        $totalFiltered  = (clone $query)->count();
        $this->hasMore  = $totalFiltered > $this->perPage;
        $sales          = $query->orderBy($this->sortBy, $this->sortDir)
                                ->take($this->perPage)
                                ->get();

        // ── Summary KPIs — date + payment filter, no search ────────
        $sumBase = Sale::where('shop_id', $this->shopId);
        if ($from && $to) {
            $sumBase->whereBetween('sale_date', [$from, $to]);
        }
        $this->applyPaymentFilter($sumBase);

        $summaryTotal  = (int) (clone $sumBase)->sum('total');
        $summaryCount  = (int) (clone $sumBase)->count();
        $summaryAvg    = $summaryCount > 0 ? (int) round($summaryTotal / $summaryCount) : 0;

        // Cash collected — scoped to same payment filter as KPIs
        $summaryCash = (int) DB::table('sale_payments')
            ->join('sales', 'sale_payments.sale_id', '=', 'sales.id')
            ->whereNull('sales.voided_at')->whereNull('sales.deleted_at')
            ->where('sales.shop_id', $this->shopId)
            ->when($from && $to, fn($q) => $q->whereBetween('sales.sale_date', [$from, $to]))
            ->when(
                $this->paymentFilter === 'credit',
                fn($q) => $q->where('sales.has_credit', true)
            )
            ->when(
                $this->paymentFilter !== 'all' && $this->paymentFilter !== 'voided' && $this->paymentFilter !== 'credit',
                fn($q) => $q->where('sales.payment_method', $this->paymentFilter)
            )
            ->when(
                $this->paymentFilter === 'voided',
                fn($q) => $q->whereNotNull('sales.voided_at')
            )
            ->where('sale_payments.payment_method', 'cash')
            ->sum('sale_payments.amount');

        $summaryCredit = (int) (clone $sumBase)->where('has_credit', true)->sum('credit_amount');

        // Refunds approved in the period come off revenue. A payment filter only takes the
        // refunds paid back the same way (cash sales ↔ cash refunds); the other methods
        // ("voided", split-paid sales) have no matching refund figure, so they show none.
        $refundFigures = app(\App\Services\Returns\RefundFigures::class);
        if ($this->paymentFilter === 'all') {
            $summaryRefunds = $from && $to
                ? $refundFigures->total($this->shopId, $from, $to)
                : (int) $refundFigures->approved($this->shopId)->sum('returns.refund_amount');
        } elseif ($from && $to && $this->paymentFilter !== 'voided') {
            $key = $this->paymentFilter === 'credit' ? 'credit' : $this->paymentFilter;
            $summaryRefunds = (int) ($refundFigures->byMethod($this->shopId, $from, $to)[$key] ?? 0);
        } else {
            $summaryRefunds = 0;
        }

        // Which of the listed sales were refunded, fully or in part
        $saleRefunds = $refundFigures->forSales($sales->pluck('id')->all());

        // One full-box sale line = one box; loose lines (pieces / packs) are
        // counted in pieces — counting every line as a box overstated boxes.
        $itemTotals = (clone $sumBase)
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->selectRaw('count(*) filter (where sale_items.is_full_box) as boxes,
                         coalesce(sum(sale_items.quantity_sold) filter (where not sale_items.is_full_box), 0) as pieces')
            ->toBase()->first();
        $summaryBoxes  = (int) ($itemTotals->boxes ?? 0);
        $summaryPieces = (int) ($itemTotals->pieces ?? 0);

        // ── Expanded detail ─────────────────────────────────────────
        $expandedSale = $this->expandedId
            ? Sale::with(['items.product', 'items.box', 'payments', 'soldBy', 'customer'])
                ->where('shop_id', $this->shopId)->find($this->expandedId)
            : null;
        $expandedGroupedItems = $expandedSale?->groupedItems();

        $activePeriodLabel = [
            'today'      => 'Today',
            'yesterday'  => 'Yesterday',
            'this_week'  => 'This Week',
            'this_month' => 'This Month',
            'last_30'    => 'Last 30 Days',
            'all'        => 'All Time',
        ][$this->dateFilter] ?? 'Custom';

        return view('livewire.shop.sales.sales-index', compact(
            'sales', 'totalFiltered',
            'summaryTotal', 'summaryRefunds', 'saleRefunds', 'summaryCount', 'summaryAvg', 'summaryCash', 'summaryCredit', 'summaryBoxes', 'summaryPieces',
            'expandedSale', 'expandedGroupedItems', 'activePeriodLabel'
        ));
    }
}
