<div class="af-card" style="font-family:var(--font)" x-data="{ f: 'all' }" wire:poll.30s="refresh">
<style>
.af-card  { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);min-width:0; }
.af-head  { padding:14px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap; }
.af-title { font-size:13px;font-weight:700;color:var(--text);margin:0; }
.af-sub   { font-size:12px;color:var(--text-dim);margin-top:2px; }
.af-pills { display:flex;gap:4px;overflow-x:auto;scrollbar-width:none;flex-wrap:nowrap;min-width:0; }
.af-pills::-webkit-scrollbar { display:none; }
.af-pill  { padding:5px 11px;border-radius:6px;font-size:12px;font-weight:600;border:1px solid transparent;background:transparent;
            color:var(--text-dim);cursor:pointer;white-space:nowrap;flex-shrink:0;transition:all var(--tr);font-family:var(--font); }
.af-pill:hover  { background:var(--surface2);color:var(--text);border-color:var(--border); }
.af-pill.active { background:var(--accent);color:#fff;border-color:var(--accent); }
.af-pill-n { font-family:var(--mono);font-size:11px;opacity:.75;margin-left:3px; }

.af-table { width:100%;border-collapse:collapse; }
.af-table thead tr { border-bottom:2px solid var(--border); }
.af-table th { padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);white-space:nowrap; }
.af-table tbody tr { border-bottom:1px solid var(--border);transition:background var(--tr); }
.af-table tbody tr:last-child { border-bottom:none; }
.af-table tbody tr:hover { background:var(--surface2); }
.af-table td { padding:0 16px;height:46px;font-size:13px;vertical-align:middle;color:var(--text-sub); }
.af-time  { font-family:var(--mono);font-size:12px;color:var(--text-dim);white-space:nowrap; }
.af-type  { display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:3px 9px;border-radius:6px;white-space:nowrap; }
.af-desc  { display:block;min-width:0;color:var(--text);max-width:320px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.af-wh    { font-size:10px;font-weight:700;padding:1px 6px;border-radius:5px;background:var(--accent-dim);color:var(--accent);margin-left:6px;flex-shrink:0; }
.af-amt   { text-align:right;font-family:var(--mono);font-weight:700;white-space:nowrap; }
.af-act   { text-align:right;white-space:nowrap;width:1%; }
.af-action { padding:4px 10px;border-radius:7px;border:1.5px solid var(--border);background:transparent;font-size:12px;font-weight:600;
             cursor:pointer;font-family:var(--font);color:var(--text-sub);transition:all var(--tr);white-space:nowrap; }
.af-action:hover { border-color:var(--red);color:var(--red); }
.af-action.edit:hover { border-color:var(--accent);color:var(--accent); }
.af-action.yes   { background:var(--red);border-color:var(--red);color:#fff; }
.af-action.yes:hover { opacity:.9;color:#fff; }

.af-flow-wrap { border-top:2px solid var(--border); }
.af-flow { width:100%;border-collapse:collapse; }
.af-flow th, .af-flow td { padding:8px 16px;text-align:right;white-space:nowrap; }
.af-flow th:first-child, .af-flow td:first-child { text-align:left; }
.af-flow th { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);border-bottom:1px solid var(--border); }
.af-flow td { font-size:13px;color:var(--text-sub); }
.af-flow td.af-num { font-family:var(--mono);font-weight:700; }
.af-flow tfoot td { border-top:2px solid var(--border);color:var(--text);font-weight:800; }
.af-flow tfoot tr + tr td { border-top:none;font-weight:600;color:var(--text-sub); }
.af-flow tfoot tr.af-bal td { border-top:2px solid var(--border);font-weight:800;color:var(--text); }
.af-flow tr.af-open td { font-weight:700;color:var(--text);border-bottom:1px solid var(--border); }
.af-flow .af-hint { font-size:11px;font-weight:500;color:var(--text-dim); }
.af-flow .af-total { border-left:1px solid var(--border); }
.af-credit { display:flex;justify-content:space-between;gap:12px;padding:10px 16px;border-top:1px solid var(--border);font-size:12px;color:var(--text-dim); }
.af-credit b { font-family:var(--mono);color:var(--amber);white-space:nowrap; }

.af-empty       { padding:48px 20px;text-align:center; }
.af-empty-title { font-size:14px;font-weight:700;color:var(--text-sub);margin-bottom:4px; }
.af-empty-sub   { font-size:13px;color:var(--text-dim); }
.af-error { margin:12px 20px 0;padding:8px 12px;border-radius:var(--rsm);border-left:3px solid var(--red);font-size:12px;color:var(--red);background:var(--red-dim); }

@media (max-width:640px) {
    .af-action { min-height:30px !important;min-width:0 !important;padding:4px 10px !important; }
    .af-pill { min-height:30px !important;min-width:0 !important;padding:5px 10px !important; }
    .af-head { padding:12px 14px; }
    .af-flow th, .af-flow td { padding:7px 10px; }
}

/* Phones: keep every column — the table scrolls sideways inside its card */
.af-scroll { overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%; }
@media (max-width:640px) {
    .af-table { width:max-content;min-width:100%; }
    .af-table th, .af-table td { white-space:nowrap; }
}
</style>

@php
    $typeMeta = [
        'sale'         => ['Sale',       'var(--green-dim)',  'var(--green)'],
        'repayment'    => ['Repayment',  'var(--accent-dim)', 'var(--accent)'],
        'return'       => ['Refund',     'var(--red-dim)',    'var(--red)'],
        'expense'      => ['Expense',    'var(--red-dim)',    'var(--red)'],
        'withdrawal'   => ['Withdrawal', 'var(--amber-dim)',  'var(--amber)'],
        'bank_deposit' => ['Deposit',    'var(--violet-dim)', 'var(--violet)'],
    ];
    $filters = [
        'all'      => ['All',        null],
        'in'       => ['Money in',   ['sale', 'repayment']],
        'expense'  => ['Expenses',   ['expense']],
        'withdrawal' => ['Withdrawals', ['withdrawal']],
        'bank_deposit' => ['Deposits', ['bank_deposit']],
        'return'   => ['Refunds',    ['return']],
    ];
    $signed = fn (int $v) => $v === 0 ? '0' : ($v > 0 ? '+' : '−') . number_format(abs($v));
    $tone   = fn (int $v) => $v === 0 ? 'var(--text-dim)' : ($v > 0 ? 'var(--green)' : 'var(--red)');
    $plain  = fn (int $v) => ($v < 0 ? '−' : '') . number_format(abs($v));
    // [channel key => balance column], 'other' has no balance
    $balOf  = fn (string $label, string $key) => $balances['rows'][$label]['values'][$key] ?? null;
    $extraLabels = ['Cash sent to the owner via MoMo', 'Owner took directly', 'Adjustments', 'Not explained'];
@endphp

<div class="af-head">
    <div>
        <div class="af-title">Today's activity</div>
        <div class="af-sub">{{ $activities->count() }} {{ $activities->count() === 1 ? 'entry' : 'entries' }} · newest first</div>
    </div>
    <div class="af-pills">
        @foreach ($filters as $key => $__f)
            @php
                [$label, $types] = $__f;
                $n = $types === null ? $activities->count() : $activities->whereIn('type', $types)->count();
            @endphp
            @if ($key === 'all' || $n > 0)
                <button type="button" class="af-pill" :class="{ active: f === '{{ $key }}' }" @click="f = '{{ $key }}'">
                    {{ $label }}<span class="af-pill-n">{{ $n }}</span>
                </button>
            @endif
        @endforeach
    </div>
</div>

@if (session()->has('error'))
    <div class="af-error">{{ session('error') }}</div>
@endif

@if ($activities->isEmpty())
    <div class="af-empty">
        <div class="af-empty-title">No activity yet</div>
        <div class="af-empty-sub">Sales, expenses and cash movements will appear here as they're recorded.</div>
    </div>
@else
    <div class="af-scroll">
        <table class="af-table">
            <thead>
                <tr>
                    <th style="width:70px">Time</th>
                    <th style="width:120px" class="af-hide-mob">Type</th>
                    <th>Description</th>
                    <th style="text-align:right">Amount</th>
                    @if ($isOpen)<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($activities as $item)
                    @php
                        [$tLabel, $tBg, $tColor] = $typeMeta[$item['type']] ?? [ucfirst($item['type']), 'var(--surface2)', 'var(--text-dim)'];
                        $isIn  = in_array($item['type'], ['sale', 'repayment']);
                        $group = $isIn ? 'in' : $item['type'];
                        $voidMethod = match ($item['type']) {
                            'expense'      => 'voidExpense',
                            'bank_deposit' => 'voidDeposit',
                            default        => 'voidWithdrawal',
                        };
                    @endphp
                    <tr wire:key="af-{{ $item['type'] }}-{{ $item['id'] }}"
                        x-show="f === 'all' || f === '{{ $group }}'"
                        x-data="{ c:false }">
                        <td class="af-time">{{ local_time($item['time'])?->format('H:i') }}</td>
                        <td class="af-hide-mob"><span class="af-type" style="background:{{ $tBg }};color:{{ $tColor }}">{{ $tLabel }}</span></td>
                        <td>
                            <div style="display:flex;align-items:center;min-width:0">
                                <span class="af-desc" title="{{ $item['label'] }}" style="{{ $item['system'] ? 'font-style:italic;color:var(--text-dim)' : '' }}">{{ $item['label'] }}</span>
                                @if (($item['fulfillment_type'] ?? null) === 'warehouse_direct')<span class="af-wh" title="Sold from warehouse stock">WH</span>@endif
                            </div>
                        </td>
                        <td class="af-amt" style="color:{{ $isIn ? 'var(--green)' : 'var(--text)' }}">
                            {{ $isIn ? '+' : '−' }}{{ number_format($item['amount']) }}
                        </td>
                        @if ($isOpen)
                            <td class="af-act">
                                @if ($item['voidable'])
                                    {{-- Deposits belong to the shop: only its manager may change them --}}
                                    @if ($item['type'] !== 'bank_deposit' || auth()->user()->isShopManager())
                                        <button type="button" class="af-action edit" x-show="!c"
                                                @click="$dispatch('dc-edit', { type: '{{ $item['type'] === 'bank_deposit' ? 'deposit' : $item['type'] }}', id: {{ $item['id'] }} })">Edit</button>
                                    @endif
                                    <button type="button" class="af-action" x-show="!c" @click="c = true">Void</button>
                                    <span x-show="c" x-cloak style="display:inline-flex;gap:4px">
                                        <button type="button" class="af-action yes" wire:click="{{ $voidMethod }}({{ $item['id'] }})">Void</button>
                                        <button type="button" class="af-action" @click="c = false">Keep</button>
                                    </span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

{{-- Where today's money is --}}
@if (! $activities->isEmpty())
    <div class="af-scroll af-flow-wrap">
        <table class="af-flow">
            <thead>
                <tr>
                    <th>Today</th>
                    @foreach ($flows['columns'] as $label)<th>{{ $label }}</th>@endforeach
                    <th class="af-total">Total</th>
                </tr>
            </thead>
            <tbody>
                @if ($balances)
                    <tr class="af-open">
                        <td>Opening balance</td>
                        @foreach ($flows['columns'] as $key => $label)
                            @php $ob = $balOf('Opening balance', $key); @endphp
                            <td class="af-num">{{ $ob === null ? '—' : $plain($ob) }}</td>
                        @endforeach
                        <td class="af-num af-total">{{ $plain((int) ($balOf('Opening balance', 'total') ?? 0)) }}</td>
                    </tr>
                @endif
                @foreach ($flows['rows'] as $rowLabel => $row)
                    <tr>
                        <td>{{ $rowLabel }}</td>
                        @foreach ($flows['columns'] as $key => $label)
                            <td class="af-num" style="color:{{ $tone($row[$key]) }}">{{ $signed($row[$key]) }}</td>
                        @endforeach
                        @php $rowTotal = array_sum($row); @endphp
                        <td class="af-num af-total" style="color:{{ $tone($rowTotal) }}">{{ $signed($rowTotal) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Change today</td>
                    @foreach ($flows['columns'] as $key => $label)
                        <td class="af-num" style="{{ $flows['net'][$key] < 0 ? 'color:var(--red)' : '' }}">{{ $signed($flows['net'][$key]) }}</td>
                    @endforeach
                    @php $netTotal = array_sum($flows['net']); @endphp
                    <td class="af-num af-total" style="{{ $netTotal < 0 ? 'color:var(--red)' : '' }}">{{ $signed($netTotal) }}</td>
                </tr>
                @if ($balances)
                    @foreach ($extraLabels as $extra)
                        @if (isset($balances['rows'][$extra]))
                            <tr>
                                <td>{{ $extra }}</td>
                                @foreach ($flows['columns'] as $key => $label)
                                    @php $ev = $balOf($extra, $key); @endphp
                                    <td class="af-num" style="color:{{ $ev === null || $ev === 0 ? 'var(--text-dim)' : $tone($ev) }}">{{ $ev === null || $ev === 0 ? '—' : $signed($ev) }}</td>
                                @endforeach
                                <td class="af-num af-total">{{ $signed((int) $balOf($extra, 'total')) }}</td>
                            </tr>
                        @endif
                    @endforeach
                    <tr class="af-bal">
                        <td>{{ $isOpen ? 'Balance now' : 'Balance at close' }}</td>
                        @foreach ($flows['columns'] as $key => $label)
                            @php $bv = $balOf('Balance at the end', $key); @endphp
                            <td class="af-num" style="{{ $bv !== null && $bv < 0 ? 'color:var(--red)' : '' }}">{{ $bv === null ? '—' : $plain($bv) }}</td>
                        @endforeach
                        @php $bt = (int) ($balOf('Balance at the end', 'total') ?? 0); @endphp
                        <td class="af-num af-total" style="{{ $bt < 0 ? 'color:var(--red)' : '' }}">{{ $plain($bt) }}</td>
                    </tr>
                @endif
            </tfoot>
        </table>
    </div>
    <div class="af-credit">
        <span>
            @if ($balances)
                Credit given today, not yet received
                <br><span class="af-hint">MoMo and bank show the money this shop's sales put into the account today.</span>
            @else
                Change does not include the opening balance, or credit given today (not yet received)
            @endif
        </span>
        <b>{{ number_format($flows['credit']) }}</b>
    </div>
@endif
</div>
