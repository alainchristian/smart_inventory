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
 * - MoMo / Bank are ONE account for the whole business. A shop's own table counts
 *   the MoMo / bank money its sales brought in and where it went (what it still
 *   holds: from 0 for a shop manager, carried since the owner's last confirmed
 *   balance for the owner). Only the whole-business table carries the real balance: it starts at the last confirmed count
 *   (ChannelBalanceEntry kind=count, never tied to a shop) and moves with every
 *   shop's flows, cash the shops sent to the owner by MoMo (which credits MoMo), and the
 *   owner's own entries. MoMo / bank "settled" to the owner stays inside the same account,
 *   so it only clears the shop's own share and never lowers the business balance.
 *   A later count that differs shows the gap as not_explained; an owner entry
 *   dated before it shrinks that gap. Without any count the opening is 0 and
 *   `anchored` is false. Shops' balances add up to the account's expected balance.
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
     * @param bool $withBusiness owner views: also the whole-business table, where MoMo and
     *                           bank carry their real balance (they are ONE account shared by
     *                           every shop). Shop managers pass false: their MoMo / bank
     *                           columns show only that shop's movement, never a balance.
     *
     * @return array{too_long:bool, shops:array<int,array>, total:?array}
     */
    public function build(?int $shopId, string $dateFrom, string $dateTo, bool $withBusiness = false): array
    {
        $allShops = Shop::orderBy('name')->get(['id', 'name']);
        $entries  = $withBusiness ? ChannelBalanceEntry::orderBy('entry_date')->orderBy('id')->get() : collect();

        $anchor = [];
        foreach (['momo', 'bank'] as $ch) {
            $anchor[$ch] = $entries->where('channel', $ch)->where('kind', 'count')
                ->filter(fn ($e) => $e->entry_date->toDateString() < $dateFrom)->last();
        }
        $earliest = collect($anchor)->filter()->map(fn ($e) => $e->entry_date->toDateString())->min();

        $sessions = DailySession::query()
            ->where('session_date', '<=', $dateTo)
            ->when($withBusiness && $earliest, fn ($q) => $q->where('session_date', '>', $earliest), fn ($q) => $q->where('session_date', '>=', $dateFrom))
            ->when(! $withBusiness && $shopId !== null, fn ($q) => $q->where('shop_id', $shopId))
            ->orderBy('session_date')->get();

        if ($sessions->count() > self::MAX_SESSIONS) {
            return ['too_long' => true, 'shops' => [], 'total' => null];
        }

        // Flows per shop and date, computed once and shared by every table
        $byShop = [];
        foreach ($sessions as $session) {
            $live = $this->sessions->computeLiveSummary($session);
            $date = \Carbon\Carbon::parse($session->session_date)->toDateString();
            $byShop[$session->shop_id][$date] = ['session' => $session, 'live' => $live, 'flows' => $this->sessions->moneyFlows($live)];
        }

        $blocks = [];
        foreach ($allShops as $shop) {
            if (! $withBusiness && $shopId !== null && $shop->id !== $shopId) {
                continue;
            }
            $blocks[$shop->id] = $this->forShop($shop, $byShop[$shop->id] ?? [], $dateFrom, $dateTo, [
                'momo' => $anchor['momo']?->entry_date->toDateString(),
                'bank' => $anchor['bank']?->entry_date->toDateString(),
            ]);
        }

        // Per location only: a single location gets no whole-business table (the real MoMo / bank
        // balance belongs to all locations together, so it is shown only in the all-locations view).
        $total = $withBusiness && $shopId === null ? $this->business($blocks, $byShop, $entries, $anchor, $dateFrom, $dateTo) : null;

        $shown = collect($blocks)
            ->when($shopId !== null, fn ($c) => $c->only([$shopId]), fn ($c) => $c->filter(fn ($b) => $b['active']))
            ->all();

        return ['too_long' => false, 'shops' => $shown, 'total' => $total];
    }

    /**
     * One shop: its drawer in full, and the MoMo / bank money ITS sales brought in and
     * where it went. The shop's own balance is what it still holds of that money: from 0
     * on a shop manager's screen, or carried since the owner's last confirmed balance
     * ($since) on the owner's.
     *
     * @param array{momo:?string,bank:?string} $since
     */
    private function forShop(Shop $shop, array $days, string $from, string $to, array $since): array
    {
        $inRange = collect($days)->filter(fn ($d, $date) => $date >= $from && $date <= $to);

        return [
            'scope'     => 'shop',
            'shop_id'   => $shop->id,
            'shop_name' => $shop->name,
            'sessions'  => $inRange->count(),
            'open_day'  => $inRange->contains(fn ($d) => $d['session']->isOpen()),
            'channels'  => [
                'cash' => $this->cash($days, $from, $to),
                'momo' => $this->movement('momo', $days, $from, $to, $since['momo']),
                'bank' => $this->movement('bank', $days, $from, $to, $since['bank']),
            ],
            'credit'    => $this->credit($shop->id, $days, $from, $to),
            'settled'   => $this->settled($inRange),
            'active'    => $inRange->isNotEmpty(),
        ];
    }

    /** The whole business: cash of every drawer, MoMo and bank as the shared accounts they are. */
    private function business(array $blocks, array $byShop, Collection $entries, array $anchor, string $from, string $to): array
    {
        $perDate = ['momo' => [], 'bank' => []];
        foreach ($byShop as $days) {
            foreach ($days as $date => $d) {
                foreach (['momo', 'bank'] as $ch) {
                    $f = $this->dayFlow($ch, $d);
                    $cur = $perDate[$ch][$date] ?? ['in' => 0, 'out' => 0, 'moved' => 0, 'passed' => 0, 'open' => false];
                    foreach (['in', 'out', 'moved', 'passed'] as $k) {
                        $cur[$k] += $f[$k];
                    }
                    $cur['open'] = $cur['open'] || $f['open'];
                    $perDate[$ch][$date] = $cur;
                }
            }
        }

        $cash = $this->blank();
        foreach ($blocks as $b) {
            foreach (self::ROW_KEYS as $k) {
                $cash[$k] += $b['channels']['cash'][$k];
            }
            $cash['estimated'] = $cash['estimated'] || $b['channels']['cash']['estimated'];
        }
        $cash['net'] = $cash['closing'] - $cash['opening'];

        $credit = ['given' => 0, 'repaid' => 0, 'written_off' => 0, 'owed_now' => 0, 'old_owed' => 0];
        foreach ($blocks as $b) {
            foreach ($credit as $k => $_) {
                $credit[$k] += $b['credit'][$k];
            }
        }

        return [
            'scope' => 'business', 'shop_id' => null, 'shop_name' => 'Whole business',
            'sessions' => array_sum(array_column($blocks, 'sessions')),
            'open_day' => collect($blocks)->contains('open_day', true),
            'channels' => [
                'cash' => $cash,
                'momo' => $this->walk('momo', $perDate['momo'], $entries, $anchor['momo'], $from, $to),
                'bank' => $this->walk('bank', $perDate['bank'], $entries, $anchor['bank'], $from, $to),
            ],
            'credit' => $credit, 'active' => true,
        ];
    }

    /**
     * The blocks of ONE table, in order: every location, then "All locations" (the real
     * MoMo / bank balance) when the owner looks at all of them.
     *
     * @return array<int, array> blocks, each with a 'title'
     */
    public function sections(array $trail): array
    {
        $out = [];
        foreach ($trail['shops'] as $b) {
            $out[] = $b + ['title' => $b['shop_name']];
        }
        if (! empty($trail['total'])) {
            $out[] = $trail['total'] + ['title' => 'All locations'];
        }

        return $out;
    }

    /**
     * Does the Cash Reconciliation agree with itself and with "Where the money is"?
     * Per location: (1) opening + cash in − cash out = expected on every session (a gap is
     * the reconciliation's "other adjustments"), and (2) the reconciliation's opening, in,
     * out and bank deposits equal the cash column of the money table.
     *
     * @param \Illuminate\Support\Collection $reconciliation getCashReconciliation()
     * @param ?array $trail build() result, or null when the money table isn't shown
     * @return array<int, array{shop_name:string, ok:bool, issues:array<int,string>}>
     */
    public function verifyCash($reconciliation, ?array $trail): array
    {
        $n = fn (int $v) => number_format(abs($v));
        $out = [];

        foreach ($reconciliation->groupBy('shop_id') as $shopId => $rows) {
            $issues = [];
            foreach ($rows as $rc) {
                if ($rc->other_adjustments !== 0) {
                    $issues[] = \Carbon\Carbon::parse($rc->date)->format('d M') . ': the lines are ' . $n($rc->other_adjustments) . ' RWF ' . ($rc->other_adjustments > 0 ? 'short of' : 'over') . ' the expected cash (an entry the lines do not list).';
                }
            }

            $cash = $trail['shops'][$shopId]['channels']['cash'] ?? null;
            if ($cash) {
                $mine = [
                    'opening'      => (int) $rows->first()->opening,
                    'cash in'      => (int) $rows->sum(fn ($r) => $r->cash_sales + $r->cash_repayments),
                    'cash out'     => (int) $rows->sum(fn ($r) => $r->cash_refunds + $r->cash_expenses + $r->cash_withdrawals),
                    'deposited to the bank' => (int) $rows->sum('cash_deposits'),
                ];
                $theirs = ['opening' => $cash['opening'], 'cash in' => $cash['in'], 'cash out' => $cash['out'], 'deposited to the bank' => $cash['moved']];
                foreach ($mine as $label => $v) {
                    if ($v !== (int) $theirs[$label]) {
                        $issues[] = "Where the money is shows {$label} " . number_format($theirs[$label]) . ' RWF, the reconciliation ' . number_format($v) . ' RWF.';
                    }
                }
            }

            $out[] = ['shop_name' => $rows->first()->shop_name, 'ok' => $issues === [], 'issues' => $issues];
        }

        return $out;
    }

    /**
     * The table as every renderer shows it: one entry per line with display
     * signs (money leaving is negative). A null value means "not tracked here":
     * MoMo and bank have no opening or closing balance in a shop's own table.
     * Lines that are zero everywhere are left out, except opening, in, out,
     * handed over and the closing balance.
     *
     * @return array<int, array{label:string, kind:string, values:array<string,?int>, plus:bool}>
     */
    public function rows(array $block): array
    {
        $ch = $block['channels'];
        $spec = [
            ['Opening balance', 'opening', 1, true, 'open'],
            ['Money in', 'in', 1, true, 'line'],
            ['Money out', 'out', -1, true, 'line'],
            ['Moved to bank', 'moved', -1, false, 'line'],
            ['Cash sent to the owner via MoMo', 'passed', -1, true, 'line'],
            ['Owner took directly', 'owner_direct', -1, false, 'line'],
            ['Adjustments', 'adjust', 1, false, 'line'],
            ['Not explained', 'unexplained', 1, false, 'gap'],
        ];
        $spec[] = ['Change in the period', 'net', 1, true, 'net'];
        $spec[] = ['Balance at the end', 'closing', 1, true, 'close'];

        $rows = [];
        foreach ($spec as [$label, $key, $sign, $always, $kind]) {
            $values = [];
            foreach (['cash', 'momo', 'bank'] as $c) {
                $balanceRow = in_array($key, ['opening', 'closing'], true);
                $values[$c] = ($balanceRow && ! $ch[$c]['tracked']) ? null : $ch[$c][$key] * $sign;
            }
            $known = array_filter($values, fn ($v) => $v !== null);
            $values['total'] = $known && count($known) === 3 ? array_sum($known) : (in_array($key, ['opening', 'closing'], true) ? null : array_sum($known));
            if (! $always && ! array_filter($known)) {
                continue;
            }
            $rows[] = ['label' => $label, 'kind' => $kind, 'values' => $values, 'plus' => ! in_array($key, ['opening', 'closing'], true)];
        }

        return $rows;
    }

    /**
     * One row per account (Cash / MoMo / Bank-card) plus a Total, read left to right:
     * started + came in − went out ± moved (+ adjustments, not explained) = balance.
     * "moved" is the net money moved between accounts (cash → bank, cash → the owner's MoMo…),
     * so it is 0 in the Total. Null = not tracked (shown as "—").
     *
     * @return array{rows:array<int,array{label:string,total:bool,cells:array<string,?int>}>, moves:array<int,string>}
     */
    public function accounts(array $block): array
    {
        $ch = $block['channels'];
        $names = ['cash' => 'Cash', 'momo' => 'MoMo', 'bank' => 'Bank / card'];
        $keys = ['started', 'in', 'out', 'moved', 'adjust', 'unexplained', 'balance'];
        $rows = [];
        $sum = array_fill_keys($keys, 0);
        $allTracked = true;

        foreach ($names as $c => $label) {
            $x = $ch[$c];
            $cells = [
                'started'     => $x['tracked'] ? $x['opening'] : null,
                'in'          => $x['in'],
                'out'         => $x['out'] + $x['owner_direct'],
                'moved'       => -($x['moved'] + $x['passed']),
                'adjust'      => $x['adjust'],
                'unexplained' => $x['unexplained'],
                'balance'     => $x['tracked'] ? $x['closing'] : null,
            ];
            $allTracked = $allTracked && $x['tracked'];
            foreach ($keys as $k) {
                $sum[$k] += (int) ($cells[$k] ?? 0);
            }
            $rows[] = ['label' => $label, 'total' => false, 'cells' => $cells];
        }
        if (! $allTracked) {
            $sum['started'] = $sum['balance'] = null;
        }
        $rows[] = ['label' => 'Total', 'total' => true, 'cells' => $sum];

        $n = fn (int $v) => number_format(abs($v));
        $moves = [];
        foreach (['cash' => 'cash', 'momo' => 'MoMo'] as $c => $name) {
            if ($ch[$c]['moved'] > 0) {
                $moves[] = "{$name} → bank {$n($ch[$c]['moved'])}";
            }
        }
        if ($ch['cash']['passed'] > 0) {
            $moves[] = "cash → the owner's MoMo {$n($ch['cash']['passed'])}";
        }

        return ['rows' => $rows, 'moves' => $moves];
    }

    /** Column key => heading for the account tables; adjustments / not explained only appear when some block has them. */
    public function accountColumns(array $blocks): array
    {
        $cols = ['started' => 'Started with', 'in' => 'Came in', 'out' => 'Went out', 'moved' => 'Moved between accounts'];
        $has = fn (string $k) => collect($blocks)->contains(fn ($b) => collect($this->accounts($b)['rows'])->contains(fn ($r) => ! $r['total'] && ($r['cells'][$k] ?? 0) !== 0));
        if ($has('adjust')) {
            $cols['adjust'] = 'Adjustments';
        }
        if ($has('unexplained')) {
            $cols['unexplained'] = 'Not explained';
        }
        $cols['balance'] = 'Balance';

        return $cols;
    }

    /** A cell of the account table: "—" for none, signed only where it matters. */
    public function accountCell(string $key, ?int $v, bool $total = false): string
    {
        if ($v === null) {
            return '—';
        }
        if (in_array($key, ['started', 'balance'], true) || ($total && $key === 'moved')) {
            return ($v < 0 ? '−' : '') . number_format(abs($v));
        }
        if ($v === 0) {
            return '—';
        }
        $signed = in_array($key, ['moved', 'adjust', 'unexplained'], true);

        return ($v < 0 ? '−' : ($signed ? '+' : '')) . number_format(abs($v));
    }

    /**
     * Things the reader should know about a block, as [tone, text, link?].
     * tone: '' | warn | bad. link: 'record' when the owner can act on it.
     * Only the whole-business table carries MoMo / bank balances, so only it has notes about them.
     *
     * @return array<int, array{0:string,1:string,2:?string}>
     */
    public function notes(array $block): array
    {
        $ch = $block['channels'];
        $n = fn (int $v) => number_format(abs($v));
        $notes = [];

        if ($block['scope'] === 'business') {
            $unanchored = array_keys(array_filter(['momo' => 'MoMo', 'bank' => 'Bank / card'], fn ($name, $c) => ! $ch[$c]['anchored'], ARRAY_FILTER_USE_BOTH));
            if ($unanchored) {
                $which = count($unanchored) === 2 ? 'MoMo and bank start' : ($unanchored[0] === 'momo' ? 'MoMo starts' : 'Bank / card starts');
                $notes[] = ['warn', "{$which} from 0 because no real balance is recorded.", 'record'];
            }
            foreach (['momo' => 'MoMo', 'bank' => 'Bank / card'] as $c => $name) {
                if ($ch[$c]['note']) {
                    $notes[] = ['', "{$name}: {$ch[$c]['note']}.", null];
                }
                if ($ch[$c]['unexplained'] !== 0) {
                    $notes[] = ['bad', "{$name} is {$n($ch[$c]['unexplained'])} RWF " . ($ch[$c]['unexplained'] < 0 ? 'lower' : 'higher') . ' than the shops\' figures. If the owner took money out directly, it has to be recorded to clear this.', 'record'];
                }
            }
        }
        if ($block['scope'] === 'shop' && array_sum($block['settled'] ?? [])) {
            $notes[] = ['', "Confirmed at close as reached the owner, inside the same account: MoMo {$n($block['settled']['momo'])} · Bank / card {$n($block['settled']['bank'])} RWF. This is a check, not a movement, so it is not in the balances above.", null];
        }
        if ($ch['cash']['unexplained'] !== 0) {
            $notes[] = ['bad', "Cash: {$n($ch['cash']['unexplained'])} RWF " . ($ch['cash']['unexplained'] < 0 ? 'short' : 'over') . ' against what the register expected (the count at close, or a day that opened with different cash than the last one kept).', null];
        }

        return $notes;
    }

    private function blank(): array
    {
        return array_fill_keys(self::ROW_KEYS, 0) + ['net' => 0, 'tracked' => true, 'anchored' => true, 'estimated' => false, 'note' => null];
    }

    /** One day's flow in one channel; "moved" is positive when money leaves the channel. */
    private function dayFlow(string $ch, array $d): array
    {
        $f = $d['flows'];

        return [
            'in'     => $f['rows']['Money in'][$ch],
            'out'    => -$f['rows']['Money out'][$ch],
            'moved'  => -$f['rows']['Moved to bank'][$ch],
            // Cash the shop sent to the owner by MoMo arrives in the MoMo account (negative = money in).
            // Settling MoMo / bank to the owner stays inside the same account: never a flow, see settledTo().
            'passed' => $ch === 'momo' && ! $d['session']->isOpen() ? -(int) $d['session']->cash_to_owner_momo : 0,
            'open'   => $d['session']->isOpen(),
        ];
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
            $f = $this->dayFlow('cash', $d);
            $opening = (int) $session->opening_balance;

            if ($running === null) {
                $row['opening'] = $opening;
            } elseif ($opening !== $running) {
                $row['unexplained'] += $opening - $running; // the day opened with other cash than the last one kept
            }
            $running = $opening;

            $row['in'] += $f['in'];
            $row['out'] += $f['out'];
            $row['moved'] += $f['moved'];
            $running += $f['in'] - $f['out'] - $f['moved'];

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
        $row['net'] = $row['closing'] - $row['opening'];

        return $row;
    }

    /**
     * What a shop's own MoMo / bank sales did in the period. Opening is what the shop still
     * held after earlier days (days after $since, the owner's last confirmed balance); with
     * no $since it starts at 0. Closing = opening + net.
     */
    private function movement(string $ch, array $days, string $from, string $to, ?string $since = null): array
    {
        $row = $this->blank();

        if ($since !== null) {
            foreach ($days as $date => $d) {
                if ($date > $since && $date < $from) {
                    $f = $this->dayFlow($ch, $d);
                    $row['opening'] += $f['in'] - $f['out'] - $f['moved'] - $f['passed'];
                }
            }
        }

        foreach ($days as $date => $d) {
            if ($date < $from || $date > $to) {
                continue;
            }
            $f = $this->dayFlow($ch, $d);
            foreach (['in', 'out', 'moved', 'passed'] as $k) {
                $row[$k] += $f[$k];
            }
            $row['estimated'] = $row['estimated'] || $f['open'];
        }
        $row['net'] = $row['in'] - $row['out'] - $row['moved'] - $row['passed'];
        $row['closing'] = $row['opening'] + $row['net'];

        return $row;
    }

    /**
     * The shared MoMo / bank account day by day: last real balance, then every shop's
     * movement, what was handed to the owner, the owner's own entries, and any later
     * count whose gap is "not explained".
     *
     * @param array<string,array{in:int,out:int,moved:int,passed:int,open:bool}> $perDate all shops added up, by date
     */
    private function walk(string $ch, array $perDate, Collection $entries, ?ChannelBalanceEntry $anchor, string $from, string $to): array
    {
        $row = $this->blank();
        $row['anchored'] = $anchor !== null;
        $running = (int) ($anchor?->amount ?? 0);
        $anchorDate = $anchor?->entry_date->toDateString();
        $firstCountSeen = $anchor !== null;
        $openSet = false;

        $mine = $entries->where('channel', $ch)->filter(fn ($e) => $anchorDate === null || $e->entry_date->toDateString() > $anchorDate);
        $dates = collect(array_keys($perDate))->merge($mine->map(fn ($e) => $e->entry_date->toDateString()))
            ->filter(fn ($d) => $anchorDate === null ? ($d >= $from && $d <= $to) : ($d > $anchorDate && $d <= $to))
            ->unique()->sort()->values();

        foreach ($dates as $date) {
            $inWindow = $date >= $from;
            if ($inWindow && ! $openSet) {
                $row['opening'] = $running;
                $openSet = true;
            }

            if ($f = $perDate[$date] ?? null) {
                $running += $f['in'] - $f['out'] - $f['moved'] - $f['passed'];
                if ($inWindow) {
                    foreach (['in', 'out', 'moved', 'passed'] as $k) {
                        $row[$k] += $f[$k];
                    }
                }
            }

            foreach ($mine->filter(fn ($e) => $e->entry_date->toDateString() === $date && $e->kind !== 'count') as $e) {
                $running += $e->kind === 'owner_withdrawal' ? -$e->amount : $e->amount;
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

        if (! $openSet) {
            // Nothing happened inside the window: the balance simply carried through
            $row['opening'] = $anchorDate === null ? 0 : $running;
        }
        $row['closing'] = $running;
        $row['net'] = $row['closing'] - $row['opening'];
        $row['estimated'] = collect($perDate)->contains(fn ($f, $date) => $date >= $from && $date <= $to && $f['open']);

        return $row;
    }

    /**
     * What the shop confirmed at close as reached the owner, per channel. This is only a
     * confirmation inside the same account: it is never a movement, so it isn't in any balance.
     */
    private function settled($days): array
    {
        $out = ['momo' => 0, 'bank' => 0];
        foreach ($days as $d) {
            if (! $d['session']->isOpen()) {
                $out['momo'] += (int) $d['session']->momo_settled;
                $out['bank'] += (int) $d['session']->card_settled + (int) $d['session']->bank_transfer_settled;
            }
        }

        return $out;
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
}
