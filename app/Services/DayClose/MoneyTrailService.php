<?php

namespace App\Services\DayClose;

use App\Models\ChannelBalanceEntry;
use App\Models\CreditWriteoff;
use App\Models\CustomerShopBalance;
use App\Models\DailySession;
use App\Models\Shop;
use App\Services\Sales\OpeningCreditService;
use Illuminate\Support\Collection;

/**
 * "Where the money is": for each shop, the path of Cash, MoMo and Bank from the
 * opening balance to the closing balance, plus the credit picture.
 *
 * Every column follows one identity:
 *   closing = opening + in − out − moved − passed_on − owner_direct + adjust + not_explained
 *
 * - Cash opens from the register's opening balance and is checked by the count.
 * - MoMo / Bank carry a real balance: it starts at the last confirmed count
 *   (ChannelBalanceEntry kind=count) and moves with the day's flows, what was
 *   passed on to the owner at close, and the owner's own entries. A later count
 *   that differs shows the gap as not_explained; an owner entry dated before it
 *   shrinks that gap. Without any count the opening is 0 and `anchored` is false.
 *
 * Money movement itself is never recomputed here: it comes from
 * DailySessionService::computeLiveSummary() + moneyFlows().
 */
class MoneyTrailService
{
    /** Sessions we will recompute in one call (each costs about 20 queries). */
    public const MAX_SESSIONS = 62;

    private const ROW_KEYS = ['opening', 'in', 'out', 'moved', 'passed', 'owner_direct', 'adjust', 'unexplained', 'closing'];

    public function __construct(private DailySessionService $sessions)
    {
    }

    /**
     * @return array{too_long:bool, shops:array<int,array>, total:?array}
     */
    public function build(?int $shopId, string $dateFrom, string $dateTo): array
    {
        $shops = $shopId !== null
            ? Shop::whereKey($shopId)->get(['id', 'name'])
            : Shop::orderBy('name')->get(['id', 'name']);

        $budget = self::MAX_SESSIONS;
        $blocks = [];

        foreach ($shops as $shop) {
            $block = $this->forShop($shop, $dateFrom, $dateTo, $budget);
            if ($block === null) {
                return ['too_long' => true, 'shops' => [], 'total' => null];
            }
            if ($shopId === null && ! $block['active']) {
                continue; // a shop with nothing in the period adds only noise
            }
            $blocks[$shop->id] = $block;
        }

        return [
            'too_long' => false,
            'shops'    => $blocks,
            'total'    => $shopId === null && count($blocks) > 1 ? $this->total($blocks) : null,
        ];
    }

    /** One shop. Null when the session budget would be exceeded. */
    private function forShop(Shop $shop, string $from, string $to, int &$budget): ?array
    {
        $entries = ChannelBalanceEntry::where('shop_id', $shop->id)->orderBy('entry_date')->orderBy('id')->get();

        $anchor = [];
        foreach (['momo', 'bank'] as $ch) {
            $anchor[$ch] = $entries->where('channel', $ch)->where('kind', 'count')
                ->filter(fn ($e) => $e->entry_date->toDateString() < $from)->last();
        }
        $earliest = collect($anchor)->filter()->map(fn ($e) => $e->entry_date->toDateString())->min();

        $sessions = DailySession::where('shop_id', $shop->id)
            ->when($earliest, fn ($q) => $q->where('session_date', '>', $earliest), fn ($q) => $q->whereBetween('session_date', [$from, $to]))
            ->where('session_date', '<=', $to)
            ->orderBy('session_date')->get()
            ->keyBy(fn ($s) => \Carbon\Carbon::parse($s->session_date)->toDateString());

        if ($sessions->count() > $budget) {
            return null;
        }
        $budget -= $sessions->count();

        // Flows per date, computed once and shared by all three channels
        $days = [];
        foreach ($sessions as $date => $session) {
            $live = $this->sessions->computeLiveSummary($session);
            $days[$date] = [
                'session' => $session,
                'live'    => $live,
                'flows'   => $this->sessions->moneyFlows($live),
            ];
        }

        $inRange = $sessions->filter(fn ($s, $d) => $d >= $from && $d <= $to);

        $channels = [
            'cash' => $this->cash($days, $from, $to),
            'momo' => $this->noncash('momo', $days, $entries, $anchor['momo'], $from, $to),
            'bank' => $this->noncash('bank', $days, $entries, $anchor['bank'], $from, $to),
        ];

        $credit = $this->credit($shop->id, $days, $from, $to);

        return [
            'shop_id'   => $shop->id,
            'shop_name' => $shop->name,
            'sessions'  => $inRange->count(),
            'open_day'  => $inRange->contains(fn ($s) => $s->isOpen()),
            'channels'  => $channels,
            'credit'    => $credit,
            'active'    => $inRange->isNotEmpty()
                || $entries->contains(fn ($e) => $e->entry_date->toDateString() >= $from && $e->entry_date->toDateString() <= $to),
        ];
    }

    /**
     * The table as every renderer shows it: one entry per line with display
     * signs (money leaving is negative). Lines that are zero everywhere are
     * left out, except opening, in, out, passed on and the closing balance.
     *
     * @return array<int, array{label:string, kind:string, values:array{cash:int,momo:int,bank:int,total:int}, plus:bool}>
     */
    public function rows(array $block): array
    {
        $ch = $block['channels'];
        $spec = [
            ['Opening balance', 'opening', 1, true, 'open'],
            ['Money in', 'in', 1, true, 'line'],
            ['Money out', 'out', -1, true, 'line'],
            ['Moved to bank', 'moved', -1, false, 'line'],
            ['Passed on to the owner', 'passed', -1, true, 'line'],
            ['Owner took directly', 'owner_direct', -1, false, 'line'],
            ['Adjustments', 'adjust', 1, false, 'line'],
            ['Not explained', 'unexplained', 1, false, 'gap'],
            ['Balance at the end', 'closing', 1, true, 'close'],
        ];

        $rows = [];
        foreach ($spec as [$label, $key, $sign, $always, $kind]) {
            $values = [];
            foreach (['cash', 'momo', 'bank'] as $c) {
                $values[$c] = $ch[$c][$key] * $sign;
            }
            $values['total'] = array_sum($values);
            if (! $always && $values['total'] === 0 && array_sum(array_map('abs', $values)) === 0) {
                continue;
            }
            $rows[] = ['label' => $label, 'kind' => $kind, 'values' => $values, 'plus' => ! in_array($key, ['opening', 'closing'], true)];
        }

        return $rows;
    }

    /**
     * Things the reader should know about a block, as [tone, text, link?].
     * tone: '' | warn | bad. link: 'record' when the owner can act on it.
     *
     * @return array<int, array{0:string,1:string,2:?string}>
     */
    public function notes(array $block): array
    {
        $ch = $block['channels'];
        $n = fn (int $v) => number_format(abs($v));
        $notes = [];

        foreach (['momo' => 'MoMo', 'bank' => 'Bank / card'] as $c => $name) {
            if (! $ch[$c]['anchored'] && $block['shop_id'] !== null) {
                $notes[] = ['warn', "No real {$name} balance has been recorded, so it starts from 0.", 'record'];
            }
            if ($ch[$c]['note']) {
                $notes[] = ['', "{$name}: {$ch[$c]['note']}.", null];
            }
            if ($ch[$c]['unexplained'] !== 0) {
                $notes[] = ['bad', "{$name} is {$n($ch[$c]['unexplained'])} RWF " . ($ch[$c]['unexplained'] < 0 ? 'lower' : 'higher') . ' than the shop\'s figures. If the owner took money out directly, it has to be recorded to clear this.', 'record'];
            }
        }
        if ($ch['cash']['unexplained'] !== 0) {
            $notes[] = ['bad', "Cash: {$n($ch['cash']['unexplained'])} RWF " . ($ch['cash']['unexplained'] < 0 ? 'short' : 'over') . ' against what the register expected (the count at close, or a day that opened with different cash than the last one kept).', null];
        }

        return $notes;
    }

    private function blank(): array
    {
        return array_fill_keys(self::ROW_KEYS, 0) + ['anchored' => true, 'estimated' => false, 'note' => null];
    }

    private function cash(array $days, string $from, string $to): array
    {
        $row = $this->blank();
        $running = null;

        foreach ($days as $date => $d) {
            if ($date < $from || $date > $to) {
                continue;
            }
            $session = $d['session'];
            $f = $d['flows'];
            $opening = (int) $session->opening_balance;

            if ($running === null) {
                $row['opening'] = $opening;
            } elseif ($opening !== $running) {
                $row['unexplained'] += $opening - $running; // the day opened with other cash than the last one kept
            }
            $running = $opening;

            $in = $f['rows']['Money in']['cash'];
            $out = -$f['rows']['Money out']['cash'];
            $moved = -$f['rows']['Moved to bank']['cash'];
            $row['in'] += $in;
            $row['out'] += $out;
            $row['moved'] += $moved;
            $running += $in - $out - $moved;

            if ($session->isOpen()) {
                $row['estimated'] = true; // expected, not counted yet
                continue;
            }

            $counted = (int) $session->actual_cash_counted;
            $row['unexplained'] += $counted - $running;
            $running = $counted;

            $retained = (int) ($session->cash_retained ?? $counted);
            $row['passed'] += $counted - $retained;
            $running = $retained;
        }

        $row['closing'] = (int) ($running ?? 0);

        return $row;
    }

    private function noncash(string $ch, array $days, Collection $entries, ?ChannelBalanceEntry $anchor, string $from, string $to): array
    {
        $row = $this->blank();
        $row['anchored'] = $anchor !== null;
        $running = (int) ($anchor?->amount ?? 0);
        $anchorDate = $anchor?->entry_date->toDateString();
        $firstCountSeen = $anchor !== null;

        $mine = $entries->where('channel', $ch)->filter(fn ($e) => $anchorDate === null || $e->entry_date->toDateString() > $anchorDate);
        $dates = collect(array_keys($days))->merge($mine->map(fn ($e) => $e->entry_date->toDateString()))
            ->filter(fn ($d) => $anchorDate === null ? ($d >= $from && $d <= $to) : ($d > $anchorDate && $d <= $to))
            ->unique()->sort()->values();

        foreach ($dates as $date) {
            $inWindow = $date >= $from;
            if ($inWindow && $row['opening'] === 0 && ! isset($row['_open_set'])) {
                $row['opening'] = $running;
                $row['_open_set'] = true;
            }

            $d = $days[$date] ?? null;
            if ($d) {
                $f = $d['flows'];
                $in = $f['rows']['Money in'][$ch];
                $out = -$f['rows']['Money out'][$ch];
                $moved = $f['rows']['Moved to bank'][$ch];           // negative = leaves, positive = arrives
                $passed = $this->passedOn($ch, $d['session']);
                $running += $in - $out + $moved - $passed;
                if ($inWindow) {
                    $row['in'] += $in;
                    $row['out'] += $out;
                    $row['moved'] += -$moved;
                    $row['passed'] += $passed;
                }
            }

            foreach ($mine->filter(fn ($e) => $e->entry_date->toDateString() === $date && $e->kind !== 'count') as $e) {
                $amt = $e->kind === 'owner_withdrawal' ? -$e->amount : $e->amount;
                $running += $amt;
                if ($inWindow) {
                    $e->kind === 'owner_withdrawal' ? $row['owner_direct'] += $e->amount : $row['adjust'] += $e->amount;
                }
            }

            $count = $mine->filter(fn ($e) => $e->entry_date->toDateString() === $date && $e->kind === 'count')->last();
            if ($count && $inWindow) {
                $gap = $count->amount - $running;
                if (! $firstCountSeen) {
                    $row['opening'] += $gap; // no earlier count: the first one fixes the starting balance
                    $row['note'] = 'Starting balance taken from the first count';
                    $firstCountSeen = true;
                } else {
                    $row['unexplained'] += $gap;
                }
                $running = $count->amount;
            }
        }

        if (! isset($row['_open_set'])) {
            // Nothing happened inside the window: the balance simply carried through
            $row['opening'] = $anchorDate === null ? 0 : $running;
        }
        unset($row['_open_set']);
        $row['closing'] = $running;
        $row['estimated'] = collect($days)->contains(fn ($d, $k) => $k >= $from && $k <= $to && $d['session']->isOpen());

        return $row;
    }

    /** What the shop passed on to the owner at close for a non-cash channel. */
    private function passedOn(string $ch, DailySession $s): int
    {
        if ($s->isOpen()) {
            return 0;
        }

        return $ch === 'momo'
            ? (int) $s->momo_settled
            : (int) $s->card_settled + (int) $s->bank_transfer_settled;
    }

    private function credit(int $shopId, array $days, string $from, string $to): array
    {
        $given = $repaid = 0;
        foreach ($days as $date => $d) {
            if ($date >= $from && $date <= $to) {
                $given += (int) $d['live']['total_sales_credit'];
                $repaid += (int) $d['live']['total_repayments'];
            }
        }

        $start = \Carbon\Carbon::parse($from, config('tenant.timezone'))->startOfDay()->utc();
        $end   = \Carbon\Carbon::parse($to, config('tenant.timezone'))->endOfDay()->utc();

        return [
            'given'       => $given,
            'repaid'      => $repaid,
            'written_off' => (int) CreditWriteoff::where('shop_id', $shopId)->whereBetween('created_at', [$start, $end])->sum('amount'),
            'owed_now'    => (int) CustomerShopBalance::where('shop_id', $shopId)->sum('outstanding_balance'),
            'old_owed'    => OpeningCreditService::stillOwed($shopId),
        ];
    }

    private function total(array $blocks): array
    {
        $channels = [];
        foreach (['cash', 'momo', 'bank'] as $ch) {
            $sum = $this->blank();
            foreach ($blocks as $b) {
                foreach (self::ROW_KEYS as $k) {
                    $sum[$k] += $b['channels'][$ch][$k];
                }
                $sum['estimated'] = $sum['estimated'] || $b['channels'][$ch]['estimated'];
                $sum['anchored']  = $sum['anchored'] && $b['channels'][$ch]['anchored'];
            }
            $channels[$ch] = $sum;
        }
        $credit = ['given' => 0, 'repaid' => 0, 'written_off' => 0, 'owed_now' => 0, 'old_owed' => 0];
        foreach ($blocks as $b) {
            foreach ($credit as $k => $_) {
                $credit[$k] += $b['credit'][$k];
            }
        }

        return [
            'shop_id' => null, 'shop_name' => 'All shops', 'sessions' => array_sum(array_column($blocks, 'sessions')),
            'open_day' => collect($blocks)->contains('open_day', true), 'channels' => $channels, 'credit' => $credit, 'active' => true,
        ];
    }
}
