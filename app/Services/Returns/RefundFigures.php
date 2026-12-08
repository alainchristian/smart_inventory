<?php

namespace App\Services\Returns;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The one source of refund figures for every money module (dashboards, reports,
 * analytics, Daily Report, Sales History).
 *
 * Rules:
 * - A refund counts on the day it was APPROVED (`returns.processed_at` is moved to
 *   the approval time; held returns have refund_amount 0 and apply no effects).
 * - Exchanges are swaps of equal value: never a refund.
 * - Rejected returns are soft-deleted: never counted.
 * - "Reduce debt" refunds (`credit_balance`) move no money but do reverse a sale,
 *   so they count in refunds / net sales under the method `credit`.
 *
 * Bounds are UTC instants (callers already turn business days into UTC).
 * $shop: null = every shop, int = one shop, int[] = these shops.
 */
class RefundFigures
{
    /** Refund method → the sale payment method it reverses. */
    public const METHOD_MAP = [
        'cash'           => 'cash',
        'mobile_money'   => 'mobile_money',
        'card'           => 'card',
        'bank_transfer'  => 'bank_transfer',
        'credit_balance' => 'credit',
    ];

    /** Approved, non-exchange returns in the window. */
    public function query(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $this->approved($shop)->whereBetween('returns.processed_at', [$from, $to]);
    }

    /** Every refund that really happened, any date (callers add their own window on returns.processed_at). */
    public function approved(int|array|null $shop = null): Builder
    {
        return DB::table('returns')
            ->whereNull('returns.deleted_at')
            ->where('returns.is_exchange', false)
            ->whereNotNull('returns.effects_applied_at')
            ->where('returns.refund_amount', '>', 0)
            ->when(is_int($shop), fn ($q) => $q->where('returns.shop_id', $shop))
            ->when(is_array($shop), fn ($q) => $q->whereIn('returns.shop_id', $shop ?: [0]));
    }

    /** approved() joined to its lines and products, for COST_BACK_SQL. */
    public function approvedItems(int|array|null $shop = null): Builder
    {
        return $this->approved($shop)
            ->join('return_items', 'return_items.return_id', '=', 'returns.id')
            ->join('products', 'products.id', '=', 'return_items.product_id');
    }

    /** Cost of the pieces that went back into stock (per return line). */
    public const COST_BACK_SQL = 'COALESCE(return_items.quantity_good, 0) * COALESCE(products.purchase_price, 0)';

    public function total(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) $this->query($shop, $from, $to)->sum('returns.refund_amount');
    }

    /** @return array{amount:int, count:int} */
    public function summary(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): array
    {
        $r = $this->query($shop, $from, $to)
            ->selectRaw('COALESCE(SUM(returns.refund_amount), 0) as amount, COUNT(*) as count')
            ->first();

        return ['amount' => (int) ($r->amount ?? 0), 'count' => (int) ($r->count ?? 0)];
    }

    /** @return array<string,int> sale payment method (cash, mobile_money, card, bank_transfer, credit) => amount */
    public function byMethod(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): array
    {
        $out = array_fill_keys(array_values(self::METHOD_MAP), 0);
        foreach ($this->query($shop, $from, $to)
            ->groupBy('returns.refund_method')
            ->selectRaw('returns.refund_method as method, SUM(returns.refund_amount) as amount')
            ->get() as $r) {
            $key = self::METHOD_MAP[$r->method] ?? 'cash';
            $out[$key] += (int) $r->amount;
        }

        return $out;
    }

    /** @return array<int,int> shop_id => amount */
    public function byShop(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->query($shop, $from, $to)
            ->groupBy('returns.shop_id')
            ->selectRaw('returns.shop_id, SUM(returns.refund_amount) as amount')
            ->pluck('amount', 'shop_id')
            ->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Refunds per business-timezone bucket of the approval time.
     *
     * @param string $bucket 'day' (Y-m-d) | 'hour' (0-23) | 'week' (Y-m-d of Monday) | 'month' (Y-m)
     * @return array<string,int>
     */
    public function byLocal(int|array|null $shop, CarbonInterface $from, CarbonInterface $to, string $bucket = 'day'): array
    {
        $expr = $this->bucketSql($bucket);

        return $this->query($shop, $from, $to)
            ->groupByRaw($expr)
            ->selectRaw("{$expr} as bucket, SUM(returns.refund_amount) as amount")
            ->pluck('amount', 'bucket')
            ->mapWithKeys(fn ($v, $k) => [(string) $k => (int) $v])->all();
    }

    /**
     * Like byLocal(), with the number of refunds and the cost that came back per bucket.
     *
     * @return array<string,array{amount:int, count:int, cost_back:int}>
     */
    public function byLocalDetailed(int|array|null $shop, CarbonInterface $from, CarbonInterface $to, string $bucket = 'day'): array
    {
        $expr = $this->bucketSql($bucket);
        $out  = [];
        foreach ($this->query($shop, $from, $to)->groupByRaw($expr)
            ->selectRaw("{$expr} as bucket, SUM(returns.refund_amount) as amount, COUNT(*) as count")->get() as $r) {
            $out[(string) $r->bucket] = ['amount' => (int) $r->amount, 'count' => (int) $r->count, 'cost_back' => 0];
        }
        foreach ($this->items($shop, $from, $to)->groupByRaw($expr)
            ->selectRaw("{$expr} as bucket, SUM(COALESCE(return_items.quantity_good, 0) * COALESCE(products.purchase_price, 0)) as cost")->get() as $r) {
            $out[(string) $r->bucket] ??= ['amount' => 0, 'count' => 0, 'cost_back' => 0];
            $out[(string) $r->bucket]['cost_back'] = (int) round((float) $r->cost);
        }

        return $out;
    }

    /** @return array<int,array<string,mixed>> the refunds themselves, newest first (transaction lists) */
    public function rows(int|array|null $shop, CarbonInterface $from, CarbonInterface $to, int $limit = 50): array
    {
        return $this->query($shop, $from, $to)
            ->leftJoin('shops', 'shops.id', '=', 'returns.shop_id')
            ->leftJoin('users', 'users.id', '=', 'returns.processed_by')
            ->leftJoin('sales', 'sales.id', '=', 'returns.sale_id')
            ->orderByDesc('returns.processed_at')
            ->limit($limit)
            ->get(['returns.id', 'returns.return_number', 'returns.processed_at', 'returns.refund_amount', 'returns.refund_method',
                'returns.customer_name', 'shops.name as shop_name', 'users.name as processed_by_name', 'sales.sale_number'])
            ->map(fn ($r) => [
                'id'            => (int) $r->id,
                'return_number' => $r->return_number,
                'date'          => \Illuminate\Support\Carbon::parse($r->processed_at, 'UTC'),
                'amount'        => (int) $r->refund_amount,
                'method'        => self::METHOD_MAP[$r->refund_method] ?? 'cash',
                'customer'      => $r->customer_name,
                'shop_name'     => $r->shop_name,
                'by'            => $r->processed_by_name,
                'sale_number'   => $r->sale_number,
            ])->all();
    }

    private function bucketSql(string $bucket): string
    {
        $tz    = config('tenant.timezone');
        $local = "(returns.processed_at AT TIME ZONE 'UTC' AT TIME ZONE '{$tz}')";

        return match ($bucket) {
            'hour'  => "EXTRACT(HOUR FROM {$local})::int",
            'week'  => "TO_CHAR(DATE_TRUNC('week', {$local}), 'YYYY-MM-DD')",
            'month' => "TO_CHAR({$local}, 'YYYY-MM')",
            default => "TO_CHAR({$local}, 'YYYY-MM-DD')",
        };
    }

    /** 'shop:12' → 12; 'all' / other location filters → null (every shop). */
    public static function shopFromFilter(?string $locationFilter): ?int
    {
        return $locationFilter && str_starts_with($locationFilter, 'shop:') ? (int) explode(':', $locationFilter)[1] : null;
    }

    /**
     * Refunded lines, per product: refunded value, pieces, pieces back in stock and
     * the purchase cost of those pieces (the cost that comes back off COGS).
     *
     * @return array<int,array{amount:int, pieces:int, good:int, cost_back:int, category_id:?int}>
     */
    public function byProduct(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->items($shop, $from, $to)
            ->groupBy('return_items.product_id', 'products.category_id')
            ->selectRaw('return_items.product_id, products.category_id,
                SUM(' . self::LINE_REFUND_SQL . ') as amount,
                SUM(return_items.quantity_returned) as pieces,
                SUM(COALESCE(return_items.quantity_good, 0)) as good,
                SUM(COALESCE(return_items.quantity_good, 0) * COALESCE(products.purchase_price, 0)) as cost_back')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->product_id => [
                'amount'      => (int) round((float) $r->amount),
                'pieces'      => (int) $r->pieces,
                'good'        => (int) $r->good,
                'cost_back'   => (int) round((float) $r->cost_back),
                'category_id' => $r->category_id !== null ? (int) $r->category_id : null,
            ]])->all();
    }

    /** Purchase cost of refunded pieces that went back into stock (comes off COGS). */
    public function costBack(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) round((float) $this->items($shop, $from, $to)
            ->sum(DB::raw('COALESCE(return_items.quantity_good, 0) * COALESCE(products.purchase_price, 0)')));
    }

    /** Refunded value per sale: sale_id => ['amount', 'pieces', 'returns' => [numbers]]. Not limited to a window. */
    public function forSales(array $saleIds): array
    {
        if ($saleIds === []) {
            return [];
        }

        $rows = DB::table('returns')
            ->whereNull('returns.deleted_at')
            ->where('returns.is_exchange', false)
            ->whereNotNull('returns.effects_applied_at')
            ->whereIn('returns.sale_id', $saleIds)
            ->orderBy('returns.id')
            ->get(['returns.sale_id', 'returns.return_number', 'returns.refund_amount']);

        $pieces = DB::table('return_items')
            ->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->whereNull('returns.deleted_at')
            ->where('returns.is_exchange', false)
            ->whereNotNull('returns.effects_applied_at')
            ->whereIn('returns.sale_id', $saleIds)
            ->groupBy('returns.sale_id')
            ->selectRaw('returns.sale_id, SUM(return_items.quantity_returned) as pieces')
            ->pluck('pieces', 'sale_id');

        $out = [];
        foreach ($rows as $r) {
            $out[$r->sale_id] ??= ['amount' => 0, 'pieces' => (int) ($pieces[$r->sale_id] ?? 0), 'returns' => []];
            $out[$r->sale_id]['amount'] += (int) $r->refund_amount;
            $out[$r->sale_id]['returns'][] = $r->return_number;
        }

        return $out;
    }

    /** Refund line value; older rows have no refund_amount and fall back to unit price × quantity. */
    public const LINE_REFUND_SQL = 'COALESCE(return_items.refund_amount, return_items.unit_price * return_items.quantity_returned)';

    private function items(int|array|null $shop, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $this->approvedItems($shop)->whereBetween('returns.processed_at', [$from, $to]);
    }
}
