<?php

namespace App\Livewire\Dashboard;

use App\Livewire\Dashboard\Concerns\ResolvesBusinessPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

class RevenueByCategory extends Component
{
    use ResolvesBusinessPeriod;

    public string  $period     = 'today';
    public ?string $from       = null;
    public ?string $to         = null;
    public array   $categories = [];
    public int     $total      = 0;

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

        $rows = DB::select("
            SELECT
                c.id AS category_id,
                COALESCE(c.name, 'Uncategorized') AS name,
                SUM(si.line_total)::bigint         AS revenue
            FROM sale_items si
            JOIN  products p ON p.id = si.product_id
            JOIN  sales    s ON s.id = si.sale_id
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE s.voided_at IS NULL AND s.deleted_at IS NULL
              AND s.sale_date BETWEEN ? AND ?
            GROUP BY c.id, c.name
        ", [$start, $end]);

        // Net of refunds approved in the period, per category of the refunded product
        $refunded = [];
        foreach (app(\App\Services\Returns\RefundFigures::class)->byProduct(null, $start, $end) as $r) {
            $refunded[$r['category_id'] ?? 0] = ($refunded[$r['category_id'] ?? 0] ?? 0) + $r['amount'];
        }
        foreach ($rows as $row) {
            $row->revenue = max(0, (int) $row->revenue - ($refunded[$row->category_id ?? 0] ?? 0));
        }
        usort($rows, fn ($a, $b) => $b->revenue <=> $a->revenue);
        $rows = array_slice($rows, 0, 6);

        $palette = ['#3b6fd4','#0e9e86','#8b5cf6','#d97706','#e11d48','#6b7494'];
        $total   = array_sum(array_column($rows, 'revenue'));
        $this->total = (int) $total;

        $this->categories = array_map(function ($row, $i) use ($total, $palette) {
            return [
                'name'    => $row->name,
                'revenue' => (int) $row->revenue,
                'pct'     => $total > 0 ? round($row->revenue / $total * 100, 1) : 0,
                'color'   => $palette[$i] ?? '#6b7494',
            ];
        }, $rows, array_keys($rows));
    }

    private function periodRange(): array
    {
        return $this->businessPeriodRange();
    }

    public function render() { return view('livewire.dashboard.revenue-by-category'); }
}
