<?php

namespace App\Services\Analytics;

use App\Models\ReturnModel;
use App\Models\ReturnItem;
use App\Models\DamagedGood;
use App\Models\Sale;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class LossAnalyticsService
{
    // processed_at / recorded_at are UTC-stored TIMESTAMP columns — $dateFrom/$dateTo
    // are business-timezone calendar dates, so interpret them in that timezone and
    // convert to UTC for the query (otherwise the boundary is off by the tz offset).
    private function parseDateRange(string $dateFrom, string $dateTo): array
    {
        return [
            Carbon::parse($dateFrom, config('tenant.timezone'))->startOfDay()->utc(),
            Carbon::parse($dateTo, config('tenant.timezone'))->endOfDay()->utc(),
        ];
    }

    // Use a short TTL when the range includes today so live data appears quickly.
    private function cacheTtl(string $dateTo): int
    {
        return Carbon::parse($dateTo, config('tenant.timezone'))->isSameDay(business_today()) ? 60 : 900;
    }

    /** Postgres SQL fragment converting a UTC-stored timestamp column to its business-timezone calendar date. */
    private function localDateSql(string $column): string
    {
        $tz = config('tenant.timezone');

        return "DATE({$column} AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}')";
    }

    /**
     * Get loss KPIs for a date range
     */
    public function getLossKpis(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_loss_kpis_v4_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            // Get returns data
            // Only refunds that really happened (same rule as RefundFigures)
            $returnsQuery = ReturnModel::whereBetween('processed_at', [$from, $to])
                ->where('is_exchange', false)
                ->whereNotNull('effects_applied_at')->where('refund_amount', '>', 0);

            $returnsQuery = $this->applyLocationFilter($returnsQuery, $locationFilter);

            $totalRefunds = $returnsQuery->sum('refund_amount');
            $returnsCount = $returnsQuery->count();

            // Damaged goods that are a loss of their own: refunded returns are already in
            // refund_amount, exchanged goods that were thrown away are not (countsAsLoss)
            $damagedQuery = DamagedGood::whereBetween('recorded_at', [$from, $to])->countsAsLoss();
            $damagedQuery = $this->applyLocationFilterForDamaged($damagedQuery, $locationFilter);

            $damagedAgg   = $damagedQuery->selectRaw('COALESCE(SUM(' . DamagedGood::LOSS_VALUE_SQL . '), 0) as total_loss, COUNT(*) as total_count')->first();
            $damagedLoss  = (int) ($damagedAgg->total_loss  ?? 0);
            $damagedCount = (int) ($damagedAgg->total_count ?? 0);

            // Calculate return rate
            $salesQuery = Sale::notVoided()
                ->whereBetween('sale_date', [$from, $to]);
            $salesQuery = $this->applyLocationFilterForSales($salesQuery, $locationFilter);

            $totalSales = $salesQuery->count();
            $returnRate = $totalSales > 0 ? ($returnsCount / $totalSales) * 100 : 0;

            // Missing pieces made up from stock for a short box: nothing came back for them
            $shortLoss = (int) $this->shortBoxesMadeUp($from, $to, $locationFilter)->sum('return_items.refund_amount');

            return [
                'short_loss' => $shortLoss,
                'total_refunds' => (int) $totalRefunds,
                'return_rate' => round($returnRate, 2),
                'returns_count' => $returnsCount,
                'damaged_loss' => (int) $damagedLoss,
                'damaged_count' => $damagedCount,
                'total_loss' => (int) ($totalRefunds + $damagedLoss + $shortLoss),
                // Money got back by selling damaged pieces on clearance (loss already counted above)
                'recovered' => $this->clearanceRecovered($from, $to, $locationFilter),
            ];
        });
    }

    /** Lines of short boxes where the missing pieces were given out of stock (refunded ones are in refunds). */
    private function shortBoxesMadeUp($from, $to, ?string $locationFilter)
    {
        $q = ReturnItem::join('returns', 'return_items.return_id', '=', 'returns.id')
            ->whereBetween('returns.processed_at', [$from, $to])
            ->whereNull('returns.deleted_at')->whereNotNull('returns.effects_applied_at')
            ->where('returns.is_short', true)->where('returns.is_exchange', true)
            ->whereRaw("COALESCE(returns.replacement_source, 'shop') <> 'mixed_box'");

        if ($locationFilter && str_starts_with($locationFilter, 'shop:')) {
            $q->where('returns.shop_id', (int) explode(':', $locationFilter)[1]);
        } elseif ($locationFilter && str_starts_with($locationFilter, 'warehouse:')) {
            $q->whereRaw('1 = 0');   // returns are taken at shops
        }

        return $q;
    }

    private function clearanceRecovered($from, $to, ?string $locationFilter): int
    {
        $q = \Illuminate\Support\Facades\DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sale_items.special_kind', 'damaged_clearance')
            ->whereNull('sales.voided_at')->whereNull('sales.deleted_at')
            ->whereBetween('sales.sale_date', [$from, $to]);

        if ($locationFilter && str_starts_with($locationFilter, 'shop:')) {
            $q->where('sales.shop_id', (int) explode(':', $locationFilter)[1]);
        } elseif ($locationFilter && str_starts_with($locationFilter, 'warehouse:')) {
            return 0;   // clearance sales happen in shops
        }

        return (int) $q->sum('sale_items.line_total');
    }

    /**
     * Get loss trend over time
     */
    public function getLossTrend(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_loss_trend_v4_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            // Get daily refunds
            $refundsQuery = ReturnModel::whereBetween('processed_at', [$from, $to])
                ->where('is_exchange', false)
                ->whereNotNull('effects_applied_at')->where('refund_amount', '>', 0)
                ->selectRaw($this->localDateSql('processed_at') . ' as date, SUM(refund_amount) as amount, COUNT(*) as count')
                ->groupBy('date')
                ->orderBy('date');

            $refundsQuery = $this->applyLocationFilter($refundsQuery, $locationFilter);
            $refunds = $refundsQuery->get()->keyBy('date');

            // Refunded returns are in the refunds above; see DamagedGood::countsAsLoss
            $damagedQuery = DamagedGood::whereBetween('recorded_at', [$from, $to])->countsAsLoss()
                ->selectRaw($this->localDateSql('recorded_at') . ' as date, SUM(' . DamagedGood::LOSS_VALUE_SQL . ') as amount, COUNT(*) as count')
                ->groupBy('date')
                ->orderBy('date');

            $damagedQuery = $this->applyLocationFilterForDamaged($damagedQuery, $locationFilter);
            $damaged = $damagedQuery->get()->keyBy('date');

            $shorts = $this->shortBoxesMadeUp($from, $to, $locationFilter)
                ->selectRaw($this->localDateSql('returns.processed_at') . ' as date, SUM(return_items.refund_amount) as amount')
                ->groupBy('date')->pluck('amount', 'date');

            // Merge and fill gaps
            $startDate = Carbon::parse($dateFrom);
            $endDate   = Carbon::parse($dateTo);
            $result = [];

            for ($date = $startDate->copy(); $date <= $endDate; $date->addDay()) {
                $dateStr = $date->format('Y-m-d');
                $result[] = [
                    'date' => $dateStr,
                    'refunds' => (int) ($refunds[$dateStr]->amount ?? 0),
                    'refunds_count' => $refunds[$dateStr]->count ?? 0,
                    'damaged_loss' => (int) ($damaged[$dateStr]->amount ?? 0),
                    'damaged_count' => $damaged[$dateStr]->count ?? 0,
                    'total_loss' => (int) (($refunds[$dateStr]->amount ?? 0) + ($damaged[$dateStr]->amount ?? 0) + ($shorts[$dateStr] ?? 0)),
                ];
            }

            return $result;
        });
    }

    /**
     * Get return reason breakdown
     */
    public function getReturnReasonBreakdown(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_return_reasons_v3_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            $query = ReturnModel::whereBetween('processed_at', [$from, $to])
                ->where('is_exchange', false)
                ->whereNotNull('effects_applied_at')->where('refund_amount', '>', 0)
                ->selectRaw('reason, COUNT(*) as count, SUM(refund_amount) as amount')
                ->groupBy('reason')
                ->orderByDesc('count');

            $query = $this->applyLocationFilter($query, $locationFilter);

            return $query->get()->map(function ($item) {
                return [
                    'reason' => $item->reason->value ?? 'Unknown',
                    'count' => $item->count,
                    'amount' => (int) $item->amount,
                ];
            })->toArray();
        });
    }

    /**
     * Get disposition type breakdown for damaged goods
     */
    public function getDispositionBreakdown(string $dateFrom, string $dateTo, ?string $locationFilter = 'all'): array
    {
        $cacheKey = "analytics_disposition_{$dateFrom}_{$dateTo}_{$locationFilter}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            $query = DamagedGood::whereBetween('recorded_at', [$from, $to])
                ->selectRaw('disposition, COUNT(*) as count, SUM(estimated_loss) as loss, SUM(quantity_damaged) as quantity')
                ->groupBy('disposition')
                ->orderByDesc('loss');

            $query = $this->applyLocationFilterForDamaged($query, $locationFilter);

            return $query->get()->map(function ($item) {
                return [
                    'disposition' => $item->disposition->value ?? 'Unknown',
                    'count' => $item->count,
                    'quantity' => $item->quantity,
                    'loss' => (int) $item->loss,
                ];
            })->toArray();
        });
    }

    /**
     * Get products with most returns/damage
     */
    public function getProblemProducts(string $dateFrom, string $dateTo, ?string $locationFilter = 'all', int $limit = 20): array
    {
        $cacheKey = "analytics_problem_products_v4_{$dateFrom}_{$dateTo}_{$locationFilter}_{$limit}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo, $locationFilter, $limit) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            // Return lines of refunds that really happened (not held, rejected or exchanges),
            // valued at what was refunded for the line (the same figure RefundFigures::byProduct uses)
            $returnItemsQuery = ReturnItem::join('returns', 'return_items.return_id', '=', 'returns.id')
                ->join('products', 'return_items.product_id', '=', 'products.id')
                ->whereBetween('returns.processed_at', [$from, $to])
                ->whereNull('returns.deleted_at')
                ->where('returns.is_exchange', false)
                ->whereNotNull('returns.effects_applied_at')
                ->where('returns.refund_amount', '>', 0)
                ->selectRaw('
                    products.id,
                    products.name,
                    COUNT(DISTINCT returns.id) as return_count,
                    SUM(return_items.quantity_returned) as returned_quantity,
                    SUM(COALESCE(return_items.refund_amount, return_items.unit_price * return_items.quantity_returned)) as refund_amount
                ')
                ->groupBy('products.id', 'products.name');

            if ($locationFilter !== 'all' && str_starts_with($locationFilter, 'shop:')) {
                $shopId = (int) explode(':', $locationFilter)[1];
                $returnItemsQuery->where('returns.shop_id', $shopId);
            }

            $returns = $returnItemsQuery->get()->keyBy('id');

            // Refunded returns are counted above; see DamagedGood::countsAsLoss
            $damagedQuery = DamagedGood::join('products', 'damaged_goods.product_id', '=', 'products.id')
                ->whereBetween('damaged_goods.recorded_at', [$from, $to])
                ->countsAsLoss()
                ->selectRaw('
                    products.id,
                    products.name,
                    COUNT(*) as damage_count,
                    SUM(damaged_goods.quantity_damaged) as damaged_quantity,
                    SUM(' . DamagedGood::LOSS_VALUE_SQL . ') as estimated_loss
                ')
                ->groupBy('products.id', 'products.name');

            $damagedQuery = $this->applyLocationFilterForDamaged($damagedQuery, $locationFilter);
            $damaged = $damagedQuery->get()->keyBy('id');

            $shorts = $this->shortBoxesMadeUp($from, $to, $locationFilter)
                ->join('products', 'return_items.product_id', '=', 'products.id')
                ->selectRaw('products.id, products.name, SUM(return_items.refund_amount) as amount')
                ->groupBy('products.id', 'products.name')->get()->keyBy('id');

            // Merge results
            $allProductIds = array_unique(array_merge($returns->keys()->toArray(), $damaged->keys()->toArray(), $shorts->keys()->toArray()));
            $result = [];

            foreach ($allProductIds as $productId) {
                $returnData = $returns[$productId] ?? null;
                $damagedData = $damaged[$productId] ?? null;
                $short = (int) ($shorts[$productId]->amount ?? 0);

                $result[] = [
                    'product_id' => $productId,
                    'product_name' => $returnData->name ?? $damagedData->name ?? $shorts[$productId]->name,
                    'return_count' => $returnData->return_count ?? 0,
                    'returned_quantity' => $returnData->returned_quantity ?? 0,
                    'refund_amount' => (int) ($returnData->refund_amount ?? 0),
                    'damage_count' => $damagedData->damage_count ?? 0,
                    'damaged_quantity' => $damagedData->damaged_quantity ?? 0,
                    'damage_loss' => (int) ($damagedData->estimated_loss ?? 0) + $short,
                    'total_loss' => (int) (($returnData->refund_amount ?? 0) + ($damagedData->estimated_loss ?? 0)) + $short,
                ];
            }

            // Sort by total loss and limit
            usort($result, fn($a, $b) => $b['total_loss'] <=> $a['total_loss']);

            return array_slice($result, 0, $limit);
        });
    }

    /**
     * Get returns by location (shop comparison)
     */
    public function getReturnsByLocation(string $dateFrom, string $dateTo): array
    {
        $cacheKey = "analytics_returns_by_location_v3_{$dateFrom}_{$dateTo}";

        return Cache::remember($cacheKey, $this->cacheTtl($dateTo), function () use ($dateFrom, $dateTo) {
            [$from, $to] = $this->parseDateRange($dateFrom, $dateTo);

            // Returns that took effect (held ones are not counted until approved; rejected are soft-deleted)
            return ReturnModel::join('shops', 'returns.shop_id', '=', 'shops.id')
                ->whereBetween('returns.processed_at', [$from, $to])
                ->whereNotNull('returns.effects_applied_at')
                ->selectRaw('
                    shops.id,
                    shops.name,
                    COUNT(returns.id) as returns_count,
                    COUNT(CASE WHEN returns.is_exchange = false AND returns.refund_amount > 0 THEN 1 END) as refunds_count,
                    SUM(CASE WHEN returns.is_exchange = false THEN returns.refund_amount ELSE 0 END) as refund_amount,
                    COUNT(CASE WHEN returns.is_exchange = true THEN 1 END) as exchanges_count
                ')
                ->groupBy('shops.id', 'shops.name')
                ->orderByDesc('returns_count')
                ->get()
                ->map(function ($item) {
                    return [
                        'shop_id' => $item->id,
                        'shop_name' => $item->name,
                        'returns_count' => $item->returns_count,
                        'refunds_count' => (int) $item->refunds_count,
                        'refund_amount' => (int) $item->refund_amount,
                        'exchanges_count' => $item->exchanges_count,
                    ];
                })->toArray();
        });
    }

    /**
     * Apply location filter to returns query
     */
    private function applyLocationFilter($query, ?string $locationFilter)
    {
        if (!$locationFilter || $locationFilter === 'all') {
            return $query;
        }

        if (str_starts_with($locationFilter, 'shop:')) {
            $shopId = (int) explode(':', $locationFilter)[1];
            return $query->where('shop_id', $shopId);
        }

        return $query;
    }

    /**
     * Apply location filter to damaged goods query
     */
    private function applyLocationFilterForDamaged($query, ?string $locationFilter)
    {
        if (!$locationFilter || $locationFilter === 'all') {
            return $query;
        }

        if (str_starts_with($locationFilter, 'shop:')) {
            $shopId = (int) explode(':', $locationFilter)[1];
            return $query->where('damaged_goods.location_type', 'shop')
                ->where('damaged_goods.location_id', $shopId);
        }

        if (str_starts_with($locationFilter, 'warehouse:')) {
            $warehouseId = (int) explode(':', $locationFilter)[1];
            return $query->where('damaged_goods.location_type', 'warehouse')
                ->where('damaged_goods.location_id', $warehouseId);
        }

        return $query;
    }

    /**
     * Apply location filter to sales query
     */
    private function applyLocationFilterForSales($query, ?string $locationFilter)
    {
        if (!$locationFilter || $locationFilter === 'all') {
            return $query;
        }

        if (str_starts_with($locationFilter, 'shop:')) {
            $shopId = (int) explode(':', $locationFilter)[1];
            return $query->where('shop_id', $shopId);
        }

        return $query;
    }
}
