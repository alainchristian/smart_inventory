<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Dashboard\Concerns\ResolvesBusinessPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

class TopPerformingShops extends Component
{
    use ResolvesBusinessPeriod;

    public string  $period   = 'today';
    public ?string $from     = null;
    public ?string $to       = null;
    public array   $topShops = [];

    public function mount(): void { $this->loadData(); }

    #[On('time-filter-changed')]
    public function refresh(string $period, ?string $from = null, ?string $to = null): void
    {
        $this->period = $period;
        $this->from   = $from;
        $this->to     = $to;
        $this->loadData();
    }

    private function loadData(): void
    {
        [$start, $end] = $this->periodRange();
        $periodDays    = max($start->diffInDays($end), 1);
        $prevStart     = $start->copy()->subDays($periodDays);
        $prevEnd       = $end->copy()->subDays($periodDays);

        $topRaw = DB::table('sales')
            ->join('shops', 'sales.shop_id', '=', 'shops.id')
            ->whereNull('sales.voided_at')
            ->whereNull('sales.deleted_at')
            ->whereBetween('sales.sale_date', [$start, $end])
            ->select('shops.id', 'shops.name', DB::raw('SUM(sales.total)::bigint as revenue'))
            ->groupBy('shops.id', 'shops.name')
            ->get();

        // Ranked on net revenue: refunds approved in the period come off each shop
        $refunds     = app(\App\Services\Returns\RefundFigures::class);
        $curRefunds  = $refunds->byShop(null, $start, $end);
        $topRaw      = $topRaw->each(fn ($s) => $s->revenue = (int) $s->revenue - (int) ($curRefunds[$s->id] ?? 0))
            ->sortByDesc('revenue')->take(3)->values();

        $prevRevs = DB::table('sales')
            ->whereNull('voided_at')
            ->whereNull('deleted_at')
            ->whereBetween('sale_date', [$prevStart, $prevEnd])
            ->whereIn('shop_id', $topRaw->pluck('id')->toArray())
            ->select('shop_id', DB::raw('SUM(total)::bigint as revenue'))
            ->groupBy('shop_id')
            ->pluck('revenue', 'shop_id');
        $prevRefunds = $refunds->byShop(null, $prevStart, $prevEnd);
        $prevRevs    = $prevRevs->map(fn ($v, $id) => (int) $v - (int) ($prevRefunds[$id] ?? 0));

        $this->topShops = $topRaw->values()->map(function ($shop, $i) use ($prevRevs) {
            $curr   = (int) $shop->revenue;
            $prev   = (int) ($prevRevs[$shop->id] ?? 0);
            $growth = $prev > 0 ? round(($curr - $prev) / $prev * 100, 1) : ($curr > 0 ? 100.0 : 0.0);
            return [
                'rank'    => $i + 1,
                'name'    => $shop->name,
                'revenue' => $curr,
                'growth'  => $growth,
            ];
        })->toArray();
    }

    private function periodRange(): array
    {
        return $this->businessPeriodRange();
    }

    public function render()
    {
        return view('livewire.dashboard.top-performing-shops');
    }
}
