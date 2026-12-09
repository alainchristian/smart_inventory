<?php

namespace App\Services\Analytics;

use App\Models\HeldSale;
use App\Models\ReturnModel;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Product;
use App\Models\Shop;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class SalesAnalyticsService
{

    /**
     * Per-line list-vs-actual difference of a price-overridden sale_item, in RWF:
     * (original − actual) × units. POSITIVE = sold below list (discount),
     * NEGATIVE = sold above list (markup). Full-box lines store box prices and
     * count as one box; pack lines store per-pack prices while quantity_sold is
     * in pieces (so ÷ sell_unit_size); single-piece lines are per piece.
     */
    private const LINE_LIST_DIFF_SQL = '(CASE
        WHEN sale_items.is_full_box = true THEN sale_items.original_unit_price - sale_items.actual_unit_price
        ELSE (sale_items.original_unit_price - sale_items.actual_unit_price) * sale_items.quantity_sold::numeric / COALESCE(NULLIF(sale_items.sell_unit_size, 0), 1)
    END)';

    /** 'discount' | 'markup' | 'mixed' (both in one row) | 'none'. */
    private static function overrideDirection(int $discountAmt, int $markupAmt): string
    {
        return match (true) {
            $discountAmt > 0 && $markupAmt > 0 => 'mixed',
            $discountAmt > 0                   => 'discount',
            $markupAmt > 0                     => 'markup',
            default                            => 'none',
        };
    }
    // ─────────────────────────────────────────────────────────────────────────
    // Date / cache helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * sale_date is a DATETIME column stored in UTC. $dateFrom/$dateTo are plain
     * business-timezone calendar dates, so they're interpreted in the business
     * timezone (Africa/Kigali) then converted to UTC for the query — otherwise
     * whereBetween would compare against UTC midnight, off by the tz offset.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function parseDateRange(string $dateFrom, string $dateTo): array
    {
        return [
            Carbon::parse($dateFrom, config('tenant.timezone'))->startOfDay()->utc(),
            Carbon::parse($dateTo, config('tenant.timezone'))->endOfDay()->utc(),
        ];
    }

    /**
     * Previous period of equal length, immediately before the current window.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function previousPeriod(string $dateFrom, string $dateTo): array
    {
        $from    = Carbon::parse($dateFrom, config('tenant.timezone'));
        $to      = Carbon::parse($dateTo, config('tenant.timezone'));
        $daySpan = $from->diffInDays($to) + 1;

        return [
            $from->copy()->subDays($daySpan)->startOfDay()->utc(),
            $from->copy()->subDay()->endOfDay()->utc(),
        ];
    }

    /**
     * Plain business-timezone calendar-date strings (Y-m-d) for the previous
     * period, for zero-fill display loops — deliberately NOT converted to UTC
     * (unlike previousPeriod()) since these are just used as CarbonPeriod
     * boundaries, not for querying UTC-stored columns.
     */
    private function previousPeriodDates(string $dateFrom, string $dateTo): array
    {
        $from    = Carbon::parse($dateFrom, config('tenant.timezone'));
        $to      = Carbon::parse($dateTo, config('tenant.timezone'));
        $daySpan = $from->diffInDays($to) + 1;

        return [
            $from->copy()->subDays($daySpan)->toDateString(),
            $from->copy()->subDay()->toDateString(),
        ];
    }

    /** Short TTL when range includes today; longer for historical ranges. */
    private function cacheTtl(string $dateTo): int
    {
        return Carbon::parse($dateTo, config('tenant.timezone'))->isSameDay(business_today()) ? 60 : 900;
    }

    /**
     * Postgres SQL fragment that converts a UTC-stored timestamp column to its
     * business-timezone calendar date, so daily GROUP BYs bucket by Kigali days
     * instead of UTC days.
     */
    private function localDateSql(string $column): string
    {
        $tz = config('tenant.timezone');

        return "DATE({$column} AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}')";
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Location filters
    // ─────────────────────────────────────────────────────────────────────────

    private function applyLocationFilter($query, ?string $locationFilter)
    {
        if (!$locationFilter || $locationFilter === 'all') {
            return $query;
        }
        if (str_starts_with($locationFilter, 'shop:')) {
            return $query->where('shop_id', (int) explode(':', $locationFilter)[1]);
        }
        return $query;
    }

    private function applyLocationFilterToJoin($query, ?string $locationFilter)
    {
        if (!$locationFilter || $locationFilter === 'all') {
            return $query;
        }
        if (str_starts_with($locationFilter, 'shop:')) {
            return $query->where('sales.shop_id', (int) explode(':', $locationFilter)[1]);
        }
        return $query;
    }

    private function applyReturnLocationFilter($query, ?string $locationFilter)
    {
        if (!$locationFilter || $locationFilter === 'all') {
            return $query;
        }
        if (str_starts_with($locationFilter, 'shop:')) {
            return $query->where('returns.shop_id', (int) explode(':', $locationFilter)[1]);
        }
        return $query;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EXISTING METHODS (datetime-corrected)
    // ─────────────────────────────────────────────────────────────────────────

    public function getRevenueKpis(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_revenue_kpis_v2_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to]         = $this->parseDateRange($dateFrom, $dateTo);
            [$prevFrom, $prevTo] = $this->previousPeriod($dateFrom, $dateTo);

            $q = $this->applyLocationFilter(Sale::notVoided()->whereBetween('sale_date', [$from, $to]), $locationFilter);
            $currentRevenue      = $q->sum('total');
            $currentTransactions = $q->count();
            $currentDiscount     = $q->sum('discount');

            $pq = $this->applyLocationFilter(Sale::notVoided()->whereBetween('sale_date', [$prevFrom, $prevTo]), $locationFilter);
            $previousRevenue      = $pq->sum('total');
            $previousTransactions = $pq->count();

            $avgValue = $currentTransactions > 0 ? $currentRevenue / $currentTransactions : 0;
            $prevAvg  = $previousTransactions > 0 ? $previousRevenue / $previousTransactions : 0;

            // Refunds approved in each window come off its sales (net sales)
            $refunds     = app(\App\Services\Returns\RefundFigures::class)->summary(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $from, $to);
            $prevRefunds = app(\App\Services\Returns\RefundFigures::class)->total(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $prevFrom, $prevTo);
            $netRevenue  = (int) $currentRevenue - $refunds['amount'];
            $prevNet     = (int) $previousRevenue - $prevRefunds;

            return [
                'total_revenue'         => (int) $currentRevenue,
                'transactions_count'    => (int) $currentTransactions,
                'avg_transaction_value' => (int) $avgValue,
                'total_discount'        => (int) $currentDiscount,
                'growth_percentage'     => $previousRevenue > 0 ? round((($currentRevenue - $previousRevenue) / $previousRevenue) * 100, 1) : null,
                'transaction_growth'    => $previousTransactions > 0 ? round((($currentTransactions - $previousTransactions) / $previousTransactions) * 100, 1) : 0,
                'avg_value_growth'      => $prevAvg > 0 ? round((($avgValue - $prevAvg) / $prevAvg) * 100, 1) : 0,
                'previous_revenue'      => (int) $previousRevenue,
                'previous_transactions' => (int) $previousTransactions,
                'refunds'               => $refunds['amount'],
                'refunds_count'         => $refunds['count'],
                'net_revenue'           => $netRevenue,
                'previous_net_revenue'  => $prevNet,
                'net_growth'            => $prevNet > 0 ? round((($netRevenue - $prevNet) / $prevNet) * 100, 1) : null,
            ];
        });
    }

    public function getItemsSoldKpi(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_items_sold_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to]         = $this->parseDateRange($dateFrom, $dateTo);
            [$prevFrom, $prevTo] = $this->previousPeriod($dateFrom, $dateTo);

            $base = fn ($f, $t) => SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.sale_date', [$f, $t]);

            $cq = $base($from, $to);
            if ($locationFilter !== 'all') $cq = $this->applyLocationFilterToJoin($cq, $locationFilter);
            $currentItems = $cq->sum('sale_items.quantity_sold');

            $pq = $base($prevFrom, $prevTo);
            if ($locationFilter !== 'all') $pq = $this->applyLocationFilterToJoin($pq, $locationFilter);
            $previousItems = $pq->sum('sale_items.quantity_sold');

            return [
                'items_sold'     => (int) $currentItems,
                'previous_items' => (int) $previousItems,
                'growth'         => $previousItems > 0 ? round((($currentItems - $previousItems) / $previousItems) * 100, 1) : null,
            ];
        });
    }

    public function getPriceOverrideStats(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_price_overrides_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            $overrideQ = $this->applyLocationFilter(
                Sale::notVoided()->where('has_price_override', true)->whereBetween('sale_date', [$from, $to]),
                $locationFilter
            );
            $overrideSalesCount = $overrideQ->count();

            $discountQ = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->whereNull('sales.voided_at')
                ->where('sale_items.price_was_modified', true)
                ->whereBetween('sales.sale_date', [$from, $to])
                // Overrides go both ways: below list (discount) or above it
                // (markup). They are summed separately so a markup never
                // offsets or inflates the discount total.
                ->selectRaw('
                    COUNT(*) as items_count,
                    SUM(CASE WHEN sale_items.actual_unit_price < sale_items.original_unit_price THEN 1 ELSE 0 END) as discount_items_count,
                    SUM(CASE WHEN sale_items.actual_unit_price > sale_items.original_unit_price THEN 1 ELSE 0 END) as markup_items_count,
                    SUM(GREATEST(' . self::LINE_LIST_DIFF_SQL . ', 0)) as total_discount_given,
                    SUM(GREATEST(-(' . self::LINE_LIST_DIFF_SQL . '), 0)) as total_markup_given
                ');
            if ($locationFilter !== 'all') $discountQ = $this->applyLocationFilterToJoin($discountQ, $locationFilter);
            $dr = $discountQ->first();

            $totalSales = $this->applyLocationFilter(Sale::notVoided()->whereBetween('sale_date', [$from, $to]), $locationFilter)->count();

            return [
                'override_sales_count' => $overrideSalesCount,
                'override_items_count' => (int) ($dr->items_count ?? 0),
                'discount_items_count' => (int) ($dr->discount_items_count ?? 0),
                'markup_items_count'   => (int) ($dr->markup_items_count ?? 0),
                // Given away below list only (markups excluded).
                'total_discount_given' => (int) round((float) ($dr->total_discount_given ?? 0)),
                // Charged above list.
                'total_markup_given'   => (int) round((float) ($dr->total_markup_given ?? 0)),
                'override_rate'        => $totalSales > 0 ? round(($overrideSalesCount / $totalSales) * 100, 1) : 0,
                'total_sales'          => $totalSales,
            ];
        });
    }

    public function getSaleTypeBreakdown(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_sale_type_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);
            $q = $this->applyLocationFilter(
                Sale::notVoided()->whereBetween('sale_date', [$from, $to])->selectRaw('type, COUNT(*) as count, SUM(total) as revenue')->groupBy('type'),
                $locationFilter
            );
            $results  = $q->get();
            $totalRev = $results->sum('revenue');

            return $results->map(function ($item) use ($totalRev) {
                $v = is_object($item->type) ? $item->type->value : $item->type;
                return [
                    'type'          => $v ?? 'unknown',
                    'label'         => match ($v) { 'full_box' => 'Full Box', 'individual_items' => 'Individual Items', default => ucfirst($v ?? 'Unknown') },
                    'count'         => (int) $item->count,
                    'revenue'       => (int) $item->revenue,
                    'revenue_share' => $totalRev > 0 ? round(($item->revenue / $totalRev) * 100, 1) : 0,
                ];
            })->toArray();
        });
    }

    public function getVoidedSalesStats(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_voided_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);
            $vq = $this->applyLocationFilter(Sale::whereNotNull('voided_at')->whereBetween('sale_date', [$from, $to]), $locationFilter);
            $totalQ = $this->applyLocationFilter(Sale::whereBetween('sale_date', [$from, $to]), $locationFilter);
            return [
                'voided_count'   => $vq->count(),
                'voided_revenue' => (int) $vq->sum('total'),
                'void_rate'      => $totalQ->count() > 0 ? round(($vq->count() / $totalQ->count()) * 100, 1) : 0,
            ];
        });
    }

    public function getRevenueTrend(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_revenue_trend_v2_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to]         = $this->parseDateRange($dateFrom, $dateTo);
            [$prevFrom, $prevTo] = $this->previousPeriod($dateFrom, $dateTo);

            $fetch = function ($f, $t) use ($locationFilter) {
                return $this->applyLocationFilter(
                    Sale::notVoided()->whereBetween('sale_date', [$f, $t])
                        ->selectRaw($this->localDateSql('sale_date') . ' as date, SUM(total) as revenue, COUNT(*) as transactions, SUM(discount) as discount_total')
                        ->groupBy('date'),
                    $locationFilter
                )->get()->keyBy('date');
            };

            $current  = $fetch($from, $to);
            $previous = $fetch($prevFrom, $prevTo);
            $refunds     = app(\App\Services\Returns\RefundFigures::class)->byLocal(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $from, $to);
            $prevRefunds = app(\App\Services\Returns\RefundFigures::class)->byLocal(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $prevFrom, $prevTo);

            // Zero-fill every calendar day in both windows, then zip them by day
            // offset so "day 3 of this period" lines up with "day 3 of last
            // period" regardless of differing month lengths. Built from the
            // original business-timezone date strings, not the UTC query
            // boundaries above (those are shifted by the tz offset).
            [$prevFromDate, $prevToDate] = $this->previousPeriodDates($dateFrom, $dateTo);
            $currentDays  = iterator_to_array(CarbonPeriod::create($dateFrom, $dateTo));
            $previousDays = iterator_to_array(CarbonPeriod::create($prevFromDate, $prevToDate));

            $result = [];
            foreach ($currentDays as $i => $date) {
                $d    = $date->format('Y-m-d');
                $s    = $current[$d] ?? null;
                $pDay = $previousDays[$i] ?? null;
                $p    = $pDay ? ($previous[$pDay->format('Y-m-d')] ?? null) : null;

                $pd = $pDay ? $pDay->format('Y-m-d') : null;
                $result[] = [
                    'date'             => $d,
                    'revenue'          => $s ? (int) $s->revenue : 0,
                    'transactions'     => $s ? (int) $s->transactions : 0,
                    'discount_total'   => $s ? (int) $s->discount_total : 0,
                    'prev_revenue'     => $p ? (int) $p->revenue : 0,
                    'refunds'          => $refunds[$d] ?? 0,
                    'net_revenue'      => ($s ? (int) $s->revenue : 0) - ($refunds[$d] ?? 0),
                    'prev_net_revenue' => ($p ? (int) $p->revenue : 0) - ($pd ? ($prevRefunds[$pd] ?? 0) : 0),
                ];
            }

            return $result;
        });
    }

    /**
     * Most recent individual sales in the period — lets an owner drill from a
     * summary number down to the actual transactions behind it.
     */
    public function getRecentTransactions(string $dateFrom, string $dateTo, ?string $locationFilter = 'all', int $limit = 15): array
    {
        $cacheKey = "analytics_recent_transactions_v2_{$dateFrom}_{$dateTo}_{$locationFilter}_{$limit}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter, $limit) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);
            $q = $this->applyLocationFilter(
                Sale::notVoided()
                    ->whereBetween('sale_date', [$from, $to])
                    ->with(['shop:id,name', 'soldBy:id,name', 'customer:id,name'])
                    ->orderByDesc('sale_date')
                    ->limit($limit),
                $locationFilter
            );

            $sales = $q->get()->map(fn ($sale) => [
                'kind'        => 'sale',
                'id'          => $sale->id,
                'sale_number' => $sale->sale_number,
                'sale_date'   => $sale->sale_date,
                'shop_name'   => $sale->shop->name ?? '—',
                'seller_name' => $sale->soldBy->name ?? '—',
                'customer'    => $sale->customer->name ?? null,
                'total'       => (int) $sale->total,
                'has_credit'  => (bool) $sale->has_credit,
            ]);
            // Refunds are transactions too: negative rows, by the time they were approved
            $refunds = collect(app(\App\Services\Returns\RefundFigures::class)->rows(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $from, $to, $limit))->map(fn ($r) => [
                'kind'        => 'refund',
                'id'          => $r['id'],
                'sale_number' => $r['return_number'],
                'sale_date'   => $r['date'],
                'shop_name'   => $r['shop_name'] ?? '—',
                'seller_name' => $r['by'] ?? '—',
                'customer'    => $r['customer'],
                'total'       => -$r['amount'],
                'has_credit'  => false,
                'refund_of'   => $r['sale_number'],
            ]);

            return $sales->concat($refunds)->sortByDesc(fn ($r) => $r['sale_date']->getTimestamp())
                ->take($limit)->values()->toArray();
        });
    }

    /**
     * Payment method split. Must read from sale_payments, not sales.payment_method —
     * a split-payment sale (is_split_payment = true) has one Sale row but several
     * payment methods; grouping by sales.payment_method attributes the whole sale
     * total to a single method and silently drops the rest. (Same rule documented
     * for DailySessionService::computeLiveSummary().)
     */
    public function getPaymentMethodBreakdown(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_payment_methods_v2_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);
            $q = SalePayment::join('sales', 'sale_payments.sale_id', '=', 'sales.id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.sale_date', [$from, $to])
                ->selectRaw('
                    sale_payments.payment_method,
                    SUM(sale_payments.amount) as revenue,
                    COUNT(DISTINCT sale_payments.sale_id) as count
                ')
                ->groupBy('sale_payments.payment_method');
            if ($locationFilter !== 'all') $q = $this->applyLocationFilterToJoin($q, $locationFilter);

            $results  = $q->get();
            $totalRev = $results->sum('revenue');
            // What was paid back the same way (approved in the period)
            $refunds  = app(\App\Services\Returns\RefundFigures::class)->byMethod(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $from, $to);

            return $results->map(function ($item) use ($totalRev, $refunds) {
                $m = $item->payment_method->value ?? $item->payment_method ?? 'Unknown';
                $count = (int) $item->count;
                $refunded = (int) ($refunds[strtolower($m)] ?? 0);
                return [
                    'method'        => $m,
                    'label'         => match (strtolower($m)) {
                        'cash' => 'Cash', 'mobile_money', 'momo' => 'Mobile Money',
                        'card' => 'Card', 'bank_transfer' => 'Bank Transfer', 'credit' => 'Credit',
                        default => ucfirst(str_replace('_', ' ', $m)),
                    },
                    'revenue'       => (int) $item->revenue,
                    'count'         => $count,
                    'avg_value'     => $count > 0 ? (int) round($item->revenue / $count) : 0,
                    'revenue_share' => $totalRev > 0 ? round(($item->revenue / $totalRev) * 100, 1) : 0,
                    'refunds'       => $refunded,
                    'net_revenue'   => (int) $item->revenue - $refunded,
                ];
            })->sortByDesc('revenue')->values()->toArray();
        });
    }

    public function getTopProducts(string $dateFrom, string $dateTo, ?string $locationFilter = 'all', int $limit = 20): array
    {
        $cacheKey = "analytics_top_products_{$dateFrom}_{$dateTo}_{$locationFilter}_{$limit}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter, $limit) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);
            $q = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.sale_date', [$from, $to])
                ->selectRaw('
                    products.id,
                    products.name,
                    sale_items.is_full_box,
                    MIN(products.selling_price) as selling_price,
                    MIN(products.purchase_price) as purchase_price,
                    SUM(sale_items.quantity_sold) as quantity_sold,
                    SUM(sale_items.line_total) as revenue,
                    COUNT(DISTINCT sales.id) as transaction_count,
                    SUM(sale_items.line_total) / NULLIF(SUM(sale_items.quantity_sold), 0) as avg_selling_price,
                    SUM(sale_items.line_total - (CASE WHEN sale_items.damaged_good_id IS NOT NULL THEN 0 ELSE products.purchase_price END * sale_items.quantity_sold)) as gross_profit,
                    SUM(
                        CASE WHEN sales.has_credit = true AND sales.total > 0
                        THEN ROUND(
                            sale_items.line_total::numeric
                            / NULLIF(sales.total::numeric, 0)
                            * sales.credit_amount::numeric
                        )
                        ELSE 0 END
                    ) as credit_revenue
                ')
                // group by sale mode too — quantity_sold is always item-count, so a
                // product sold both by-box and by-item must not be blended into one row
                ->groupBy('products.id', 'products.name', 'sale_items.is_full_box')
                ->orderByDesc('revenue')->limit($limit);
            if ($locationFilter !== 'all') $q = $this->applyLocationFilterToJoin($q, $locationFilter);

            $results  = $q->get();
            $totalRev = $results->sum('revenue');

            $products = Product::whereIn('id', $results->pluck('id')->unique())
                ->get(['id', 'items_per_box'])->keyBy('id');

            return $results->map(function ($item) use ($totalRev, $products) {
                $product    = $products[$item->id];
                $isFullBox  = (bool) $item->is_full_box;
                $displayQty = $product->itemsToDisplayQty((int) $item->quantity_sold, $isFullBox);

                return [
                    'product_id'        => $item->id,
                    'product_name'      => $item->name,
                    'quantity_sold'     => $displayQty,
                    'is_full_box'       => $isFullBox,
                    'revenue'           => (int) $item->revenue,
                    'gross_profit'      => (int) $item->gross_profit,
                    'margin_pct'        => $item->revenue > 0 ? round(($item->gross_profit / $item->revenue) * 100, 1) : 0,
                    'transaction_count' => (int) $item->transaction_count,
                    'avg_selling_price' => $product->displayUnitPrice((int) $item->avg_selling_price, $isFullBox),
                    'revenue_share'     => $totalRev > 0 ? round(($item->revenue / $totalRev) * 100, 1) : 0,
                    'credit_revenue'    => (int) $item->credit_revenue,
                    'credit_pct'        => $item->revenue > 0
                        ? round(($item->credit_revenue / $item->revenue) * 100, 1)
                        : 0,
                ];
            })->toArray();
        });
    }

    public function getShopPerformance(string $dateFrom, string $dateTo): array
    {
        $cacheKey = "analytics_shop_performance_v2_{$dateFrom}_{$dateTo}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo) {
            [$from, $to]         = $this->parseDateRange($dateFrom, $dateTo);
            [$prevFrom, $prevTo] = $this->previousPeriod($dateFrom, $dateTo);

            $current = Sale::notVoided()
                ->join('shops', 'sales.shop_id', '=', 'shops.id')
                ->whereBetween('sale_date', [$from, $to])
                ->selectRaw('shops.id, shops.name,
                    SUM(sales.total) as revenue, COUNT(sales.id) as transactions, AVG(sales.total) as avg_transaction,
                    SUM(sales.discount) as total_discount,
                    SUM(CASE WHEN sales.has_price_override = true THEN 1 ELSE 0 END) as override_count')
                ->groupBy('shops.id', 'shops.name')->orderByDesc('revenue')->get();

            $totalRevenue = $current->sum('revenue');
            $previous     = Sale::notVoided()->whereBetween('sale_date', [$prevFrom, $prevTo])
                ->selectRaw('shop_id, SUM(total) as revenue')->groupBy('shop_id')->get()->keyBy('shop_id');
            $refunds      = app(\App\Services\Returns\RefundFigures::class)->byShop(null, $from, $to);

            return $current->map(function ($item) use ($previous, $totalRevenue, $refunds) {
                $prevRev = $previous[$item->id]->revenue ?? 0;
                return [
                    'shop_id'          => $item->id,
                    'shop_name'        => $item->name,
                    'revenue'          => (int) $item->revenue,
                    'transactions'     => (int) $item->transactions,
                    'avg_transaction'  => (int) $item->avg_transaction,
                    'total_discount'   => (int) $item->total_discount,
                    'override_count'   => (int) $item->override_count,
                    'revenue_share'    => $totalRevenue > 0 ? round(($item->revenue / $totalRevenue) * 100, 1) : 0,
                    'growth'           => $prevRev > 0 ? round((($item->revenue - $prevRev) / $prevRev) * 100, 1) : null,
                    'previous_revenue' => (int) $prevRev,
                    'refunds'          => (int) ($refunds[$item->id] ?? 0),
                    'net_revenue'      => (int) $item->revenue - (int) ($refunds[$item->id] ?? 0),
                ];
            })->toArray();
        });
    }

    public function getSalesByHour(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_sales_by_hour_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);
            $q = $this->applyLocationFilter(
                Sale::notVoided()->whereBetween('sale_date', [$from, $to])
                    // sale_date is UTC — bucket by the business-timezone hour
                    ->selectRaw("EXTRACT(HOUR FROM sale_date AT TIME ZONE 'UTC' AT TIME ZONE '" . config('tenant.timezone') . "') as hour, COUNT(*) as count, SUM(total) as revenue")
                    ->groupBy('hour')->orderBy('hour'),
                $locationFilter
            );
            $results = $q->get()->keyBy('hour');
            $filled  = [];
            for ($h = 0; $h < 24; $h++) {
                $filled[] = ['hour' => $h, 'label' => sprintf('%02d:00', $h), 'count' => (int) ($results[$h]->count ?? 0), 'revenue' => (int) ($results[$h]->revenue ?? 0)];
            }
            return $filled;
        });
    }

    public function getRevenueSparkline(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_sparkline_{$dateFrom}_{$dateTo}_{$locationFilter}";
        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);
            $q = $this->applyLocationFilter(
                Sale::notVoided()->whereBetween('sale_date', [$from, $to])->selectRaw($this->localDateSql('sale_date') . ' as date, SUM(total) as revenue')->groupBy('date')->orderBy('date'),
                $locationFilter
            );
            return $q->get()->pluck('revenue')->map(fn ($v) => (int) $v)->toArray();
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // NEW METHODS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Gross profit KPIs: revenue, cost, gross profit, margin %, net revenue
     * (after returns), with period-over-period growth.
     * Owner-sensitive: purchase_price is used in margin calculations.
     */
    public function getGrossProfitKpis(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_gross_profit_v2_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to]         = $this->parseDateRange($dateFrom, $dateTo);
            [$prevFrom, $prevTo] = $this->previousPeriod($dateFrom, $dateTo);

            // Current period item-level aggregates
            $itemQ = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.sale_date', [$from, $to])
                ->selectRaw('
                    SUM(sale_items.line_total) as revenue,
                    SUM(CASE WHEN sale_items.damaged_good_id IS NOT NULL THEN 0 ELSE products.purchase_price END * sale_items.quantity_sold) as total_cost,
                    SUM(sale_items.line_total - (CASE WHEN sale_items.damaged_good_id IS NOT NULL THEN 0 ELSE products.purchase_price END * sale_items.quantity_sold)) as gross_profit
                ');
            if ($locationFilter !== 'all') $itemQ = $this->applyLocationFilterToJoin($itemQ, $locationFilter);
            $cur = $itemQ->first();

            // Refunds approved in the period come off revenue; the goods that went
            // back into stock give their cost back (RefundFigures, shared by every module)
            $figures       = app(\App\Services\Returns\RefundFigures::class);
            $shop          = \App\Services\Returns\RefundFigures::shopFromFilter($locationFilter);
            $totalReturned = $figures->total($shop, $from, $to);
            $costBack      = $figures->costBack($shop, $from, $to);

            $revenue     = (int) ($cur->revenue ?? 0);
            $netRevenue  = $revenue - $totalReturned;
            $totalCost   = (int) ($cur->total_cost ?? 0) - $costBack;
            $grossProfit = $netRevenue - $totalCost;
            $marginPct   = $netRevenue > 0 ? round(($grossProfit / $netRevenue) * 100, 1) : 0;

            // Previous period
            $prevQ = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.sale_date', [$prevFrom, $prevTo])
                ->selectRaw('SUM(sale_items.line_total) as revenue, SUM(sale_items.line_total - (CASE WHEN sale_items.damaged_good_id IS NOT NULL THEN 0 ELSE products.purchase_price END * sale_items.quantity_sold)) as gross_profit');
            if ($locationFilter !== 'all') $prevQ = $this->applyLocationFilterToJoin($prevQ, $locationFilter);
            $prev = $prevQ->first();

            $prevRefunds     = $figures->total($shop, $prevFrom, $prevTo);
            $prevRevenue     = (int) ($prev->revenue ?? 0) - $prevRefunds;
            $prevGrossProfit = (int) ($prev->gross_profit ?? 0) - $prevRefunds + $figures->costBack($shop, $prevFrom, $prevTo);
            $prevMarginPct   = $prevRevenue > 0 ? round(($prevGrossProfit / $prevRevenue) * 100, 1) : 0;

            return [
                'revenue'              => $revenue,
                'total_cost'           => $totalCost,
                'gross_profit'         => $grossProfit,
                'margin_pct'           => $marginPct,
                'net_revenue'          => $netRevenue,
                'total_returned'       => (int) $totalReturned,
                'gross_profit_growth'  => $prevGrossProfit > 0 ? round((($grossProfit - $prevGrossProfit) / $prevGrossProfit) * 100, 1) : null,
                'revenue_growth'       => $prevRevenue > 0 ? round((($netRevenue - $prevRevenue) / $prevRevenue) * 100, 1) : 0,
                'cost_back'            => $costBack,
                'margin_delta'         => round($marginPct - $prevMarginPct, 1),
                'prev_gross_profit'    => $prevGrossProfit,
                'prev_margin_pct'      => $prevMarginPct,
            ];
        });
    }

    /**
     * Day-by-day scorecard for the selected period.
     * Each row: date, revenue, transactions, items sold, discounts,
     *           returns count/amount, gross profit, margin %.
     */
    public function getDailyScorecard(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_daily_scorecard_v2_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            // Sale-level daily aggregates
            $salesData = $this->applyLocationFilter(
                Sale::notVoided()->whereBetween('sale_date', [$from, $to])
                    ->selectRaw($this->localDateSql('sale_date') . ' as day, SUM(total) as revenue, COUNT(*) as transactions, SUM(discount) as discounts')
                    ->groupBy('day')->orderBy('day'),
                $locationFilter
            )->get()->keyBy('day');

            // Item-level daily aggregates (gross profit requires product join)
            $itemQ = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.sale_date', [$from, $to])
                ->selectRaw('
                    ' . $this->localDateSql('sales.sale_date') . ' as day,
                    SUM(sale_items.quantity_sold) as items_sold,
                    SUM(sale_items.line_total - (CASE WHEN sale_items.damaged_good_id IS NOT NULL THEN 0 ELSE products.purchase_price END * sale_items.quantity_sold)) as gross_profit
                ')
                ->groupBy('day');
            if ($locationFilter !== 'all') $itemQ = $this->applyLocationFilterToJoin($itemQ, $locationFilter);
            $itemsData = $itemQ->get()->keyBy('day');

            // Refunds per day of approval (shared figures): amount, count, cost back
            $returnsData = app(\App\Services\Returns\RefundFigures::class)->byLocalDetailed(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $from, $to);

            // Fill every calendar day in the range (business-timezone date strings)
            $result = [];
            foreach (CarbonPeriod::create($dateFrom, $dateTo) as $date) {
                $d       = $date->format('Y-m-d');
                $s       = $salesData[$d]  ?? null;
                $i       = $itemsData[$d]  ?? null;
                $r       = $returnsData[$d] ?? null;
                $rev     = $s ? (int) $s->revenue : 0;
                $refund  = $r ? $r['amount'] : 0;
                // Profit after refunds: the refund comes off, the restocked goods' cost comes back
                $gp      = ($i ? (int) $i->gross_profit : 0) - $refund + ($r ? $r['cost_back'] : 0);

                $result[] = [
                    'date'            => $d,
                    'day_label'       => $date->format('D, M d'),
                    'is_today'        => $d === business_today()->toDateString(),
                    'revenue'         => $rev,
                    'transactions'    => $s ? (int) $s->transactions : 0,
                    'items_sold'      => $i ? (int) $i->items_sold : 0,
                    'discounts'       => $s ? (int) $s->discounts : 0,
                    'gross_profit'    => $gp,
                    'margin_pct'      => ($rev - $refund) > 0 ? round(($gp / ($rev - $refund)) * 100, 1) : 0,
                    'returns_count'   => $r ? $r['count'] : 0,
                    'returned_amount' => $refund,
                    'net_revenue'     => $rev - $refund,
                ];
            }

            return $result;
        });
    }

    /**
     * Returns impact: total returns, refunded revenue, net revenue,
     * return rate, items returned, top returned products.
     */
    public function getReturnsImpact(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_returns_impact_v3_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            // Only returns that took effect (held ones count once approved, rejected never)
            $returnQ = ReturnModel::whereBetween('processed_at', [$from, $to])->whereNotNull('effects_applied_at');
            if ($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:')) {
                $returnQ->where('shop_id', (int) explode(':', $locationFilter)[1]);
            }

            $returnsCount    = (clone $returnQ)->where(fn ($q) => $q->where('is_exchange', true)->orWhere('refund_amount', '>', 0))->count();
            $returnedRevenue = app(\App\Services\Returns\RefundFigures::class)->total(\App\Services\Returns\RefundFigures::shopFromFilter($locationFilter), $from, $to);
            $exchangeCount   = (clone $returnQ)->where('is_exchange', true)->count();

            // Items returned
            $itemsReturned = (int) DB::table('return_items')
                ->join('returns', 'return_items.return_id', '=', 'returns.id')
                ->whereBetween('returns.processed_at', [$from, $to])
                ->whereNull('returns.deleted_at')
                ->whereNotNull('returns.effects_applied_at')
                ->when($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:'), function ($q) use ($locationFilter) {
                    $q->where('returns.shop_id', (int) explode(':', $locationFilter)[1]);
                })
                ->sum('return_items.quantity_returned');

            // Top returned products
            $topReturnedProducts = DB::table('return_items')
                ->join('returns', 'return_items.return_id', '=', 'returns.id')
                ->join('products', 'return_items.product_id', '=', 'products.id')
                ->whereBetween('returns.processed_at', [$from, $to])
                ->whereNull('returns.deleted_at')
                ->whereNotNull('returns.effects_applied_at')
                ->when($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:'), function ($q) use ($locationFilter) {
                    $q->where('returns.shop_id', (int) explode(':', $locationFilter)[1]);
                })
                ->selectRaw('products.name as product_name, SUM(return_items.quantity_returned) as qty_returned, COUNT(DISTINCT returns.id) as return_count')
                ->groupBy('products.id', 'products.name')
                ->orderByDesc('qty_returned')
                ->limit(10)
                ->get()
                ->map(fn ($r) => ['product_name' => $r->product_name, 'qty_returned' => (int) $r->qty_returned, 'return_count' => (int) $r->return_count])
                ->toArray();

            // Gross sales for return rate
            $grossRevenue = (int) $this->applyLocationFilter(
                Sale::notVoided()->whereBetween('sale_date', [$from, $to]),
                $locationFilter
            )->sum('total');

            return [
                'returns_count'        => $returnsCount,
                'returned_revenue'     => $returnedRevenue,
                'exchange_count'       => $exchangeCount,
                'refund_only_count'    => $returnsCount - $exchangeCount,
                'items_returned'       => $itemsReturned,
                'gross_revenue'        => $grossRevenue,
                'net_revenue'          => $grossRevenue - $returnedRevenue,
                'return_rate'          => $grossRevenue > 0 ? round(($returnedRevenue / $grossRevenue) * 100, 1) : 0,
                'top_returned_products' => $topReturnedProducts,
            ];
        });
    }

    /**
     * Full price modification audit trail: who changed what, when, on which sale,
     * original vs actual price, discount amount, reason, and approval status.
     */
    public function getPriceAuditLog(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_price_audit_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            $q = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->join('shops', 'sales.shop_id', '=', 'shops.id')
                ->join('users as seller', 'sales.sold_by', '=', 'seller.id')
                ->leftJoin('users as approver', 'sales.price_override_approved_by', '=', 'approver.id')
                ->whereNull('sales.voided_at')
                ->where('sale_items.price_was_modified', true)
                ->whereBetween('sales.sale_date', [$from, $to])
                ->selectRaw('
                    sales.id as sale_id,
                    sales.sale_date,
                    sales.sale_number,
                    shops.name as shop_name,
                    seller.name as seller_name,
                    seller.role::text as seller_role,
                    products.id as product_id,
                    products.name as product_name,
                    products.purchase_price,
                    products.items_per_box,
                    SUM(sale_items.quantity_sold) as quantity_sold,
                    COUNT(sale_items.id) as line_count,
                    MAX(CASE WHEN sale_items.is_full_box = true THEN 1 ELSE 0 END) as has_full_box,
                    MIN(CASE WHEN sale_items.is_full_box = false THEN 1 ELSE 0 END) as has_item_sale,
                    AVG(sale_items.original_unit_price) as original_unit_price,
                    AVG(sale_items.actual_unit_price) as actual_unit_price,
                    SUM(sale_items.line_total) as line_total,
                    SUM(' . self::LINE_LIST_DIFF_SQL . ') as total_discount,
                    SUM(GREATEST(' . self::LINE_LIST_DIFF_SQL . ', 0)) as discount_amount,
                    SUM(GREATEST(-(' . self::LINE_LIST_DIFF_SQL . '), 0)) as markup_amount,
                    MAX(CASE WHEN sale_items.original_unit_price > 0
                        THEN (sale_items.original_unit_price - sale_items.actual_unit_price) * 100.0 / sale_items.original_unit_price
                        ELSE 0 END) as max_discount_pct,
                    MAX(sale_items.sell_unit_name) as unit_name,
                    MAX(sale_items.sell_unit_size) as unit_size,
                    COUNT(DISTINCT COALESCE(sale_items.sell_unit_size, 1)) as unit_kinds,
                    MAX(sale_items.price_modification_reason) as price_modification_reason,
                    MAX(sale_items.price_modification_reference) as price_modification_reference,
                    approver.name as approved_by_name,
                    sales.price_override_approved_at
                ')
                ->groupBy('sales.id', 'sales.sale_date', 'sales.sale_number', 'shops.name', 'seller.name', 'seller.role',
                         'products.id', 'products.name', 'products.purchase_price', 'products.items_per_box',
                         'approver.name', 'sales.price_override_approved_at')
                ->orderByDesc('sales.sale_date');

            if ($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:')) {
                $q->where('sales.shop_id', (int) explode(':', $locationFilter)[1]);
            }

            $sales = $q->get()->map(function ($item) {
                $lineCount = (int) $item->line_count;
                $hasFullBox = (bool) $item->has_full_box;
                $hasItemSale = (bool) $item->has_item_sale;
                $totalItems = (int) $item->quantity_sold;
                $itemsPerBox = (int) $item->items_per_box;

                // Calculate number of boxes (if all sales were full boxes) — reuses the
                // same items-per-box conversion as Product::itemsToDisplayQty() so this
                // stays consistent with the Sale detail page and Top Products table.
                $product  = new Product(['items_per_box' => $itemsPerBox]);
                $boxCount = $hasFullBox ? $product->itemsToDisplayQty($totalItems, true) : 0;

                // Format quantity display
                if ($hasFullBox && !$hasItemSale) {
                    // All full box sales
                    $quantityDisplay = $boxCount . ' box' . ($boxCount > 1 ? 'es' : '') . ' (' . $totalItems . ' items)';
                } elseif (!$hasFullBox && $hasItemSale && (int) $item->unit_kinds === 1 && (int) $item->unit_size > 1) {
                    // All sold in one pack size (e.g. Dozen)
                    $packs = intdiv($totalItems, (int) $item->unit_size);
                    $quantityDisplay = \App\Models\ProductSellUnit::quantityLabel($packs, false, $item->unit_name) . ' (' . $totalItems . ' items)';
                } elseif (!$hasFullBox && $hasItemSale) {
                    // All item sales
                    $quantityDisplay = $totalItems . ' item' . ($totalItems > 1 ? 's' : '');
                } else {
                    // Mixed: boxes + items
                    $quantityDisplay = 'Mixed (' . $totalItems . ' items)';
                }

                // Sign convention (see LINE_LIST_DIFF_SQL): total_discount and
                // discount_pct are POSITIVE below list, NEGATIVE above list.
                // price_change / change_pct are the same figures as actual − list.
                $originalTotal = $item->line_total + $item->total_discount;
                $discountPct = $originalTotal > 0
                    ? round(($item->total_discount / $originalTotal) * 100, 1)
                    : 0;
                $totalDiscount = (int) round((float) $item->total_discount);
                $discountAmt   = (int) round((float) $item->discount_amount);
                $markupAmt     = (int) round((float) $item->markup_amount);

                $lineCost = $item->purchase_price * $item->quantity_sold;
                $margin   = $item->line_total > 0
                    ? round((($item->line_total - $lineCost) / $item->line_total) * 100, 1)
                    : 0;

                return [
                    'source'              => 'sale',
                    'sale_id'             => (int) $item->sale_id,
                    'sale_date'           => Carbon::parse($item->sale_date),
                    'sale_number'         => $item->sale_number,
                    'shop_name'           => $item->shop_name,
                    'seller_name'         => $item->seller_name,
                    'seller_role'         => $item->seller_role,
                    'product_name'        => $item->product_name,
                    'quantity_sold'       => $totalItems,
                    'quantity_display'    => $quantityDisplay,
                    'line_count'          => $lineCount,
                    'is_full_box'         => $hasFullBox,
                    'original_unit_price' => (int) $item->original_unit_price,
                    'actual_unit_price'   => (int) $item->actual_unit_price,
                    'total_discount'      => $totalDiscount,
                    'discount_pct'        => $discountPct,
                    'price_change'        => -$totalDiscount,
                    'change_pct'          => -$discountPct,
                    'discount_amount'     => $discountAmt,
                    'markup_amount'       => $markupAmt,
                    'direction'           => self::overrideDirection($discountAmt, $markupAmt),
                    // Largest single-line discount % — the figure the POS compares to
                    // price_override_threshold (per line; a markup is negative, never over).
                    'max_discount_pct'    => round((float) $item->max_discount_pct, 1),
                    'margin_at_sale'      => $margin,
                    'line_total'          => (int) $item->line_total,
                    'reason'              => $item->price_modification_reason,
                    'reference'           => $item->price_modification_reference,
                    'approved_by'         => $item->approved_by_name,
                    'approved_at'         => $item->price_override_approved_at,
                    'is_approved'         => $item->price_override_approved_at !== null,
                    'is_rejected'         => false,
                    'rejected_by'         => null,
                    'rejected_reason'     => null,
                ];
            })->toArray();

            // ── Pending pre-checkout holds (HeldSale) — same period/shop filter,
            // merged in so the audit trail is the single place both override
            // sources surface, not just completed sales.
            $heldQ = HeldSale::where('needs_price_approval', true)
                ->whereBetween('created_at', [$from, $to])
                ->with(['seller', 'shop', 'approvedBy', 'rejectedBy'])
                ->orderByDesc('created_at');

            if ($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:')) {
                $heldQ->where('shop_id', (int) explode(':', $locationFilter)[1]);
            }

            $held = $heldQ->get()->map(function (HeldSale $h) {
                $cart = collect($h->cart_data ?? []);
                $modifiedLines = $cart->filter(fn ($l) => !empty($l['price_modified']));
                // Cart prices are per box / per pack / per piece and qty is in the
                // same unit, so (list − price) × qty is the line's difference.
                $lineDiff    = fn ($l) => (((int) ($l['original_price'] ?? $l['price'])) - (int) $l['price']) * (int) ($l['qty'] ?? 1);
                $discount    = (int) $modifiedLines->sum($lineDiff);
                $discountAmt = (int) $modifiedLines->sum(fn ($l) => max($lineDiff($l), 0));
                $markupAmt   = (int) $modifiedLines->sum(fn ($l) => max(-$lineDiff($l), 0));
                $listTotal   = (int) $modifiedLines->sum(fn ($l) => ((int) ($l['original_price'] ?? $l['price'])) * (int) ($l['qty'] ?? 1));
                $heldPct     = $listTotal > 0 ? round($discount / $listTotal * 100, 1) : 0;
                $maxPct      = (float) $modifiedLines->map(function ($l) {
                    $orig = (int) ($l['original_price'] ?? $l['price']);
                    return $orig > 0 ? ($orig - (int) $l['price']) * 100 / $orig : 0;
                })->max();
                $reason = $modifiedLines->pluck('price_modification_reason')->filter()->unique()->implode('; ');

                return [
                    'source'              => 'held',
                    'sale_id'             => $h->id,
                    'sale_date'           => $h->created_at,
                    'sale_number'         => $h->hold_reference,
                    'shop_name'           => $h->shop?->name,
                    'seller_name'         => $h->seller?->name,
                    'seller_role'         => $h->seller?->role instanceof \BackedEnum ? $h->seller->role->value : $h->seller?->role,
                    'product_name'        => 'Held cart pending checkout',
                    'quantity_sold'       => $h->item_count,
                    'quantity_display'    => $h->item_count . ' item(s)',
                    'line_count'          => $h->item_count,
                    'is_full_box'         => false,
                    'original_unit_price' => null,
                    'actual_unit_price'   => $h->cart_total,
                    'total_discount'      => $discount,
                    'discount_pct'        => $heldPct,
                    'price_change'        => -$discount,
                    'change_pct'          => -$heldPct,
                    'discount_amount'     => $discountAmt,
                    'markup_amount'       => $markupAmt,
                    'direction'           => self::overrideDirection($discountAmt, $markupAmt),
                    'max_discount_pct'    => round($maxPct, 1),
                    'margin_at_sale'      => null,
                    'line_total'          => $h->cart_total,
                    'reason'              => $reason ?: null,
                    'reference'           => null,
                    'approved_by'         => $h->approvedBy?->name,
                    'approved_at'         => $h->override_approved_at,
                    'is_approved'         => $h->isApproved(),
                    'is_rejected'         => $h->isRejected(),
                    'rejected_by'         => $h->rejectedBy?->name,
                    'rejected_reason'     => $h->rejected_reason,
                ];
            })->toArray();

            return collect($held)
                ->concat($sales)
                ->sortByDesc('sale_date')
                ->values()
                ->all();
        });
    }

    /**
     * Per-seller performance: revenue, transactions, avg order, items sold,
     * gross profit (owner only), discounts given, override count, void count.
     */
    public function getSellerPerformance(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_seller_performance_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            // Non-voided sales stats per seller
            $salesQ = Sale::notVoided()
                ->join('users', 'sales.sold_by', '=', 'users.id')
                ->join('shops', 'sales.shop_id', '=', 'shops.id')
                ->whereBetween('sale_date', [$from, $to])
                ->selectRaw('
                    users.id as user_id,
                    users.name as seller_name,
                    shops.name as shop_name,
                    COUNT(sales.id) as transactions,
                    SUM(sales.total) as revenue,
                    AVG(sales.total) as avg_order,
                    SUM(sales.discount) as total_discount,
                    SUM(CASE WHEN sales.has_price_override = true THEN 1 ELSE 0 END) as override_count
                ')
                ->groupBy('users.id', 'users.name', 'shops.name');
            if ($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:')) {
                $salesQ->where('sales.shop_id', (int) explode(':', $locationFilter)[1]);
            }
            $salesStats = $salesQ->get()->keyBy('user_id');

            // Voided sales count per seller
            $voidQ = Sale::whereNotNull('voided_at')
                ->join('users', 'sales.sold_by', '=', 'users.id')
                ->whereBetween('sale_date', [$from, $to])
                ->selectRaw('users.id as user_id, COUNT(*) as void_count')
                ->groupBy('users.id');
            if ($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:')) {
                $voidQ->where('sales.shop_id', (int) explode(':', $locationFilter)[1]);
            }
            $voidStats = $voidQ->get()->keyBy('user_id');

            // Gross profit & items per seller (requires product join)
            $gpQ = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->join('users', 'sales.sold_by', '=', 'users.id')
                ->whereNull('sales.voided_at')
                ->whereBetween('sales.sale_date', [$from, $to])
                ->selectRaw('
                    users.id as user_id,
                    SUM(sale_items.quantity_sold) as items_sold,
                    SUM(sale_items.line_total - (CASE WHEN sale_items.damaged_good_id IS NOT NULL THEN 0 ELSE products.purchase_price END * sale_items.quantity_sold)) as gross_profit
                ')
                ->groupBy('users.id');
            if ($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:')) {
                $gpQ->where('sales.shop_id', (int) explode(':', $locationFilter)[1]);
            }
            $gpStats = $gpQ->get()->keyBy('user_id');

            $totalRevenue = $salesStats->sum('revenue');

            return $salesStats->map(function ($s) use ($voidStats, $gpStats, $totalRevenue) {
                $gp  = $gpStats[$s->user_id] ?? null;
                $rev = (int) $s->revenue;
                $gpp = $gp ? (int) $gp->gross_profit : 0;

                return [
                    'user_id'        => $s->user_id,
                    'seller_name'    => $s->seller_name,
                    'shop_name'      => $s->shop_name,
                    'transactions'   => (int) $s->transactions,
                    'revenue'        => $rev,
                    'avg_order'      => (int) $s->avg_order,
                    'items_sold'     => $gp ? (int) $gp->items_sold : 0,
                    'total_discount' => (int) $s->total_discount,
                    'override_count' => (int) $s->override_count,
                    'void_count'     => (int) ($voidStats[$s->user_id]->void_count ?? 0),
                    'gross_profit'   => $gpp,
                    'margin_pct'     => $rev > 0 ? round(($gpp / $rev) * 100, 1) : 0,
                    'revenue_share'  => $totalRevenue > 0 ? round(($rev / $totalRevenue) * 100, 1) : 0,
                ];
            })->sortByDesc('revenue')->values()->toArray();
        });
    }

    /**
     * Customer repeat analysis: unique customers, repeat rate, top customers
     * by revenue, purchase frequency.
     */
    public function getCustomerRepeatAnalysis(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_customer_repeat_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            $q = $this->applyLocationFilter(
                Sale::notVoided()
                    ->whereBetween('sale_date', [$from, $to])
                    ->whereNotNull('customer_name')
                    ->selectRaw('
                        customer_name, customer_phone,
                        COUNT(*) as purchase_count,
                        SUM(total) as total_spent,
                        AVG(total) as avg_order,
                        MIN(sale_date) as first_purchase,
                        MAX(sale_date) as last_purchase
                    ')
                    ->groupBy('customer_name', 'customer_phone')
                    ->orderByDesc('total_spent')
                    ->limit(50),
                $locationFilter
            );

            $customers = $q->get();

            // Walk-in (no customer name) totals
            $walkInQ = $this->applyLocationFilter(
                Sale::notVoided()->whereBetween('sale_date', [$from, $to])->whereNull('customer_name'),
                $locationFilter
            );
            $walkInCount   = $walkInQ->count();
            $walkInRevenue = (int) $walkInQ->sum('total');

            $totalCustomers  = $customers->count();
            $repeatCustomers = $customers->where('purchase_count', '>', 1)->count();
            $repeatRate      = $totalCustomers > 0 ? round(($repeatCustomers / $totalCustomers) * 100, 1) : 0;

            return [
                'total_customers'   => $totalCustomers,
                'repeat_customers'  => $repeatCustomers,
                'repeat_rate'       => $repeatRate,
                'walkin_count'      => $walkInCount,
                'walkin_revenue'    => $walkInRevenue,
                'top_customers'     => $customers->take(25)->map(fn ($c) => [
                    'name'           => $c->customer_name,
                    'phone'          => $c->customer_phone,
                    'purchase_count' => (int) $c->purchase_count,
                    'total_spent'    => (int) $c->total_spent,
                    'avg_order'      => (int) $c->avg_order,
                    'first_purchase' => $c->first_purchase,
                    'last_purchase'  => $c->last_purchase,
                    'is_repeat'      => $c->purchase_count > 1,
                ])->toArray(),
            ];
        });
    }
}