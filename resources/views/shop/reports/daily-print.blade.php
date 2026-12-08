<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daily Report — {{ $shop->name ?? 'Shop' }}</title>
<style>
* { box-sizing:border-box; margin:0; padding:0; }

body {
    font-family:'Segoe UI', Arial, sans-serif;
    font-size:13px;
    color:#000;
    background:#fff;
}

.page { max-width:800px; margin:0 auto; padding:32px 36px; }

.doc-header {
    display:flex; justify-content:space-between; align-items:flex-start;
    border-bottom:3px solid #000; padding-bottom:18px; margin-bottom:20px;
}
.doc-header .brand { font-size:24px; font-weight:800; letter-spacing:-.5px; }
.doc-header .sub   { font-size:13px; color:#000; margin-top:4px; }
.doc-header .doc-type { text-align:right; }
.doc-header .doc-type .title  { font-size:20px; font-weight:700; text-transform:uppercase; letter-spacing:1px; }
.doc-header .doc-type .period { font-size:14px; color:#000; margin-top:3px; }

.meta-row {
    display:flex; gap:24px; flex-wrap:wrap; padding:12px 16px;
    border:1px solid #000; border-radius:6px; margin-bottom:24px;
}
.meta-item { }
.meta-label { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.6px; color:#000; }
.meta-value { font-size:15px; font-weight:700; color:#000; margin-top:2px; }

.section-heading {
    font-size:13px; font-weight:700; text-transform:uppercase; letter-spacing:.8px;
    color:#000; border-bottom:1px solid #000; padding-bottom:6px; margin-bottom:10px;
}

/* Grid — pairs shorter tables side by side to cut down on blank space,
   same idea as the on-screen report. Wide/itemized tables span both
   columns. */
.grid   { display:grid; grid-template-columns:repeat(2, minmax(0,1fr)); gap:18px 24px; margin-bottom:20px; grid-auto-flow:dense; }
.span-2 { grid-column:span 2; }
.cell table, .cell p { margin-bottom:0; }

table { width:100%; border-collapse:collapse; font-size:13px; margin-bottom:24px; }
thead th {
    background:#000; color:#fff; padding:9px 12px; text-align:left;
    font-size:12px; font-weight:700; letter-spacing:.4px;
}
thead th:last-child, tbody td:last-child { text-align:right; }
tbody tr:nth-child(even) { background:#f4f4f4; }
tbody td { padding:8px 12px; border-bottom:1px solid #000; }
tfoot td { padding:9px 12px; font-weight:700; border-top:2px solid #000; }
tfoot td:last-child { text-align:right; }

.doc-footer {
    margin-top:28px; padding-top:12px; border-top:1px solid #000;
    text-align:center; font-size:12px; color:#000;
}

.print-btn {
    display:block; margin:20px auto 0; padding:10px 28px; background:#000; color:#fff;
    border:none; border-radius:6px; font-size:14px; font-weight:600; cursor:pointer; letter-spacing:.3px;
}

@media print {
    body { padding:0; }
    .page { padding:18px 22px; }
    .no-print { display:none !important; }
    thead th { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    .cell { break-inside:avoid; }
}

@media(max-width:640px) {
    .grid { grid-template-columns:1fr; }
    .span-2 { grid-column:span 1; }
    /* Scroll sideways, never shrink narrower than the card. Forcing
       `table { display:block }` here (the previous approach) makes the
       browser generate an anonymous table box for the rows that ignores
       the table's own width:100% rule, so a narrow (e.g. 2-column) table
       shrinks to its content width and leaves the rest of the card blank —
       table stays display:table and .cell (its real block-level ancestor,
       already wrapping every table) becomes the scroll container. */
    .cell { overflow-x:auto; -webkit-overflow-scrolling:touch;
             scrollbar-width:none; -ms-overflow-style:none; }
    .cell::-webkit-scrollbar { display:none; height:0; }
    table { width:max-content; min-width:100%; }
}
</style>
</head>
<body>
@php
    $from = \Carbon\Carbon::parse($dateFrom);
    $to   = \Carbon\Carbon::parse($dateTo);
    $period = $from->isSameDay($to) ? $from->format('d M Y') : $from->format('d M Y') . ' – ' . $to->format('d M Y');

    $channels = [
        ['label' => 'Cash',         'amount' => $summary['total_sales_cash']],
        ['label' => 'Mobile Money', 'amount' => $summary['total_sales_momo']],
        ['label' => 'Card',          'amount' => $summary['total_sales_card']],
        ['label' => 'Bank Transfer', 'amount' => $summary['total_sales_bank_transfer']],
        ['label' => 'Credit (not yet collected)', 'amount' => $summary['total_sales_credit'], 'uncollected' => true],
        ['label' => 'Other',         'amount' => $summary['total_sales_other']],
    ];

    $paymentByCustomerTables = [
        ['label' => 'Cash — by Customer',          'data' => $summary['cash_by_customer']],
        ['label' => 'Mobile Money — by Customer',  'data' => $summary['momo_by_customer']],
        ['label' => 'Card — by Customer',          'data' => $summary['card_by_customer']],
        ['label' => 'Bank Transfer — by Customer', 'data' => $summary['bank_by_customer']],
    ];
@endphp

<div class="page">

    <div class="doc-header">
        <div>
            <div class="brand">{{ config('tenant.name') }}</div>
            <div class="sub">{{ $shop->name ?? '' }}</div>
        </div>
        <div class="doc-type">
            <div class="title">Daily Report</div>
            <div class="period">{{ $period }}</div>
        </div>
    </div>

    <div class="meta-row">
        <div class="meta-item">
            <div class="meta-label">Shop</div>
            <div class="meta-value">{{ $shop->name ?? '—' }}</div>
        </div>
        <div class="meta-item">
            <div class="meta-label">Period</div>
            <div class="meta-value">{{ $period }}</div>
        </div>
        <div class="meta-item">
            <div class="meta-label">Transactions</div>
            <div class="meta-value">{{ number_format($summary['transaction_count']) }}</div>
        </div>
        <div class="meta-item">
            <div class="meta-label">Printed</div>
            <div class="meta-value">{{ now()->format('d M Y, H:i') }}</div>
        </div>
        <div class="meta-item">
            <div class="meta-label">View</div>
            <div class="meta-value">{{ $viewMode === 'transactions' ? 'Transactions' : 'Summary' }}</div>
        </div>
    </div>

    @php $isSingleDay = $dateFrom === $dateTo; @endphp

    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#000;margin-bottom:8px">As of Right Now — Not Affected by the Period Below</div>
    <div class="cell" style="margin-bottom:20px">
        <div class="section-heading">Business Position</div>
        <table>
            <thead>
                <tr>
                    <th>Metric</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Cash on Hand — Owned Now</td>
                    <td style="text-align:right">{{ number_format($position['cash']) }} RWF</td>
                </tr>
                <tr>
                    <td>Outstanding Receivables — Assumed Held</td>
                    <td style="text-align:right">{{ number_format($summary['outstanding_receivables']) }} RWF</td>
                </tr>
                @if(($summary['old_credit_receivables'] ?? 0) > 0)
                <tr>
                    <td style="padding-left:20px">of which from before the system (old credit)</td>
                    <td style="text-align:right">{{ number_format($summary['old_credit_receivables']) }} RWF</td>
                </tr>
                @endif
            </tbody>
        </table>
    </div>

    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#000;margin-bottom:8px">{{ $period }}</div>
    <div class="grid">

    @if($viewMode === 'summary')
    <div class="cell">
        <div class="section-heading">Summary</div>
        <table>
            <thead>
                <tr>
                    <th>Metric</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Boxes Sold</td>
                    <td style="text-align:right">{{ number_format($summary['total_boxes_sold']) }}</td>
                </tr>
                <tr>
                    <td>Items Sold (individual / pack)</td>
                    <td style="text-align:right">{{ number_format($summary['total_items_sold'] ?? 0) }}</td>
                </tr>
                <tr><td colspan="2" style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;border-top:1px solid #000;padding-top:6px">Revenue</td></tr>
                <tr>
                    <td>Total Sales</td>
                    <td style="text-align:right">{{ number_format($summary['total_sales']) }} RWF</td>
                </tr>
                @if(($summary['total_refunds'] ?? 0) > 0)
                <tr>
                    <td>Refunds ({{ $summary['refunds_count'] }} {{ \Illuminate\Support\Str::plural('return', $summary['refunds_count']) }})</td>
                    <td style="text-align:right">−{{ number_format($summary['total_refunds']) }} RWF</td>
                </tr>
                <tr>
                    <td>Net Sales</td>
                    <td style="text-align:right;font-weight:700">{{ number_format($summary['net_sales']) }} RWF</td>
                </tr>
                @endif
                <tr>
                    <td>— of which Total Credits</td>
                    <td style="text-align:right">{{ number_format($summary['total_sales_credit']) }} RWF</td>
                </tr>
                <tr>
                    <td>Credit Repayments Received</td>
                    <td style="text-align:right">{{ number_format($summary['total_repayments']) }} RWF</td>
                </tr>
                <tr><td colspan="2" style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;border-top:1px solid #000;padding-top:6px">Expenses</td></tr>
                <tr>
                    <td>Total Expenses</td>
                    <td style="text-align:right">−{{ number_format($summary['total_expenses']) }} RWF</td>
                </tr>
                <tr>
                    <td>Owner Withdrawals</td>
                    <td style="text-align:right">−{{ number_format($summary['total_withdrawals']) }} RWF</td>
                </tr>
                @php $balance = (int) $summary['total_sales'] - (int) $summary['total_sales_credit'] + (int) $summary['total_repayments'] - (int) ($summary['total_refunds_money'] ?? 0) - (int) $summary['total_expenses'] - (int) $summary['total_withdrawals']; @endphp
                <tr style="font-weight:700">
                    <td>Balance</td>
                    <td style="text-align:right">{{ $balance < 0 ? '−' : '' }}{{ number_format(abs($balance)) }} RWF</td>
                </tr>
            </tbody>
        </table>
    </div>
    @if(! empty($moneyTrail))
        @include('reports.partials.money-trail-print', ['trail' => $moneyTrail, 'variant' => 'shop'])
    @endif
    @endif

    @if($viewMode === 'transactions')
    <div class="cell span-2">
        <div class="section-heading">All Sales</div>
        @if(count($summary['all_sales']) > 0)
        <table>
            <thead>
                <tr>
                    <th>Sale #</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Boxes</th>
                    <th>Amount (RWF)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($summary['all_sales'] as $row)
                <tr>
                    <td>{{ $row->sale_number }}</td>
                    <td>{{ \Carbon\Carbon::parse($row->sale_date)->format('d M Y') }}</td>
                    <td>{{ $row->customer_name ?? '—' }}</td>
                    <td style="text-align:right">{{ number_format($row->boxes) }}</td>
                    <td style="text-align:right">{{ number_format($row->total) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Grand Total</td>
                    <td style="text-align:right">{{ number_format(collect($summary['all_sales'])->sum('boxes')) }}</td>
                    <td style="text-align:right">{{ number_format(collect($summary['all_sales'])->sum('total')) }}</td>
                </tr>
            </tfoot>
        </table>
        @else
        <p>No sales in this period.</p>
        @endif
    </div>
    @endif

    @if($viewMode === 'summary')
    <div class="cell {{ !$isSingleDay ? 'span-2' : '' }}">
        <div class="section-heading">Cash Register</div>
        @if($cashRegister->isEmpty())
        <p>No cash session opened {{ $isSingleDay ? 'on this date' : 'in this period' }}.</p>
        @elseif($isSingleDay)
        @php $day = $cashRegister->first(); @endphp
        <table>
            <thead>
                <tr>
                    <th>Metric</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Opening Balance</td>
                    <td style="text-align:right">{{ number_format($day->opening) }} RWF</td>
                </tr>
                <tr>
                    <td>Closing Balance{{ $day->is_open ? ' (as of now)' : '' }}</td>
                    <td style="text-align:right">{{ number_format($day->closing) }} RWF</td>
                </tr>
                @unless($day->is_open)
                <tr>
                    <td>Variance</td>
                    <td style="text-align:right">{{ $day->variance > 0 ? '+' : '' }}{{ number_format($day->variance) }} RWF</td>
                </tr>
                @endunless
                <tr>
                    <td>MoMo Movement</td>
                    <td style="text-align:right">{{ number_format($day->momo) }} RWF</td>
                </tr>
                <tr>
                    <td>Bank Movement</td>
                    <td style="text-align:right">{{ number_format($day->bank) }} RWF</td>
                </tr>
            </tbody>
        </table>
        @else
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Opening</th>
                    <th>Closing</th>
                    <th>Variance</th>
                    <th>MoMo Movement</th>
                    <th>Bank Movement</th>
                </tr>
            </thead>
            <tbody>
                @foreach($cashRegister as $day)
                <tr>
                    <td>{{ $day->date->format('d M Y') }}</td>
                    <td style="text-align:right">{{ number_format($day->opening) }}</td>
                    <td style="text-align:right">{{ number_format($day->closing) }}</td>
                    <td style="text-align:right">@if($day->is_open) — @else {{ $day->variance > 0 ? '+' : '' }}{{ number_format($day->variance) }} @endif</td>
                    <td style="text-align:right">{{ number_format($day->momo) }}</td>
                    <td style="text-align:right">{{ number_format($day->bank) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Total Variance</td>
                    <td style="text-align:right">{{ number_format($cashRegister->whereNotNull('variance')->sum('variance')) }}</td>
                    <td style="text-align:right">{{ number_format($cashRegister->sum('momo')) }}</td>
                    <td style="text-align:right">{{ number_format($cashRegister->sum('bank')) }}</td>
                </tr>
            </tfoot>
        </table>
        @endif
    </div>

    <div class="cell">
        <div class="section-heading">Sold by Product</div>
        @if(count($summary['sold_by_product'] ?? []) > 0)
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Boxes</th>
                    <th>Items</th>
                    <th>Amount (RWF)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($summary['sold_by_product'] as $row)
                <tr>
                    <td>{{ $row->product_name }}</td>
                    <td style="text-align:right">{{ $row->boxes > 0 ? number_format($row->boxes) : '' }}</td>
                    <td style="text-align:right">{{ $row->items > 0 ? number_format($row->items) : '' }}</td>
                    <td style="text-align:right">{{ number_format($row->amount) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td style="text-align:right">{{ number_format($summary['total_boxes_sold']) }}</td>
                    <td style="text-align:right">{{ number_format($summary['total_items_sold'] ?? 0) }}</td>
                    <td style="text-align:right">{{ number_format(collect($summary['sold_by_product'])->sum('amount')) }}</td>
                </tr>
            </tfoot>
        </table>
        @else
        <p>Nothing sold in this period.</p>
        @endif
    </div>

    <div class="cell">
        <div class="section-heading">Distribution by Payment Channel</div>
        <table>
            <thead>
                <tr>
                    <th>Channel</th>
                    <th>Amount (RWF)</th>
                    <th>Share</th>
                </tr>
            </thead>
            <tbody>
                @foreach($channels as $channel)
                    @if($channel['amount'] > 0)
                    <tr style="{{ !empty($channel['uncollected']) ? 'font-style:italic;color:#555' : '' }}">
                        <td>{{ $channel['label'] }}</td>
                        <td style="text-align:right">{{ number_format($channel['amount']) }}</td>
                        <td style="text-align:right">{{ number_format($summary['total_sales'] > 0 ? ($channel['amount'] / $summary['total_sales']) * 100 : 0, 1) }}%</td>
                    </tr>
                    @endif
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td style="text-align:right">{{ number_format($summary['total_sales']) }}</td>
                    <td style="text-align:right">100.0%</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif

    @if($viewMode === 'transactions')
    @foreach($paymentByCustomerTables as $table)
        @if(count($table['data']) > 0)
        <div class="cell">
            <div class="section-heading">{{ $table['label'] }}</div>
            <table>
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Sales</th>
                        <th>Amount (RWF)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($table['data'] as $row)
                    <tr>
                        <td>{{ $row->customer_name }}</td>
                        <td style="text-align:right">{{ number_format($row->sales_count) }}</td>
                        <td style="text-align:right">{{ number_format($row->amount) }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td style="text-align:right">{{ number_format(collect($table['data'])->sum('sales_count')) }}</td>
                        <td style="text-align:right">{{ number_format(collect($table['data'])->sum('amount')) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @endif
    @endforeach

    @if(count($summary['credits_by_customer']) > 0)
    <div class="cell">
        <div class="section-heading">Detailed Credits — by Customer</div>
        <table>
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Sales</th>
                    <th>Amount (RWF)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($summary['credits_by_customer'] as $row)
                <tr>
                    <td>{{ $row->customer_name }}</td>
                    <td style="text-align:right">{{ number_format($row->sales_count) }}</td>
                    <td style="text-align:right">{{ number_format($row->amount) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td style="text-align:right">{{ number_format(collect($summary['credits_by_customer'])->sum('sales_count')) }}</td>
                    <td style="text-align:right">{{ number_format($summary['total_sales_credit']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif

    @if(count($summary['repayments_by_customer']) > 0)
    <div class="cell">
        <div class="section-heading">Credit Repayments — by Customer</div>
        <table>
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Repayments</th>
                    <th>Amount (RWF)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($summary['repayments_by_customer'] as $row)
                <tr>
                    <td>{{ $row->customer_name }}</td>
                    <td style="text-align:right">{{ number_format($row->repayment_count) }}</td>
                    <td style="text-align:right">{{ number_format($row->amount) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td style="text-align:right">{{ number_format(collect($summary['repayments_by_customer'])->sum('repayment_count')) }}</td>
                    <td style="text-align:right">{{ number_format($summary['total_repayments']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif

    @if(count($summary['deposits_detailed']) > 0)
    <div class="cell span-2">
        <div class="section-heading">Bank Deposits</div>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Source</th>
                    <th>Reference</th>
                    <th>Notes</th>
                    <th>Amount (RWF)</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $printDepositSourceLabels = ['cash' => 'Cash', 'mobile_money' => 'MoMo'];
                @endphp
                @foreach($summary['deposits_detailed'] as $row)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($row->session_date)->format('d M Y') }}</td>
                    <td>{{ $printDepositSourceLabels[$row->source] ?? ucfirst($row->source) }}</td>
                    <td>{{ $row->bank_reference ?: '—' }}</td>
                    <td>{{ $row->notes ?: '—' }}</td>
                    <td style="text-align:right">{{ number_format($row->amount) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Total</td>
                    <td style="text-align:right">{{ number_format($summary['total_deposits']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif

    <div class="cell span-2">
        <div class="section-heading">Detailed Expenses</div>
        @if(count($summary['expenses_detailed']) > 0)
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Payment Method</th>
                    <th>Amount (RWF)</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $printPayMethodLabels = ['cash' => 'Cash', 'mobile_money' => 'MoMo', 'bank_transfer' => 'Bank', 'other' => 'Other'];
                @endphp
                @foreach($summary['expenses_detailed'] as $row)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($row->session_date)->format('d M Y') }}</td>
                    <td>{{ $row->category }}</td>
                    <td>{{ $row->description ?: '—' }}</td>
                    <td>{{ $printPayMethodLabels[$row->payment_method] ?? ucfirst($row->payment_method) }}</td>
                    <td style="text-align:right">{{ number_format($row->amount) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4">Total</td>
                    <td style="text-align:right">{{ number_format($summary['total_expenses']) }}</td>
                </tr>
            </tfoot>
        </table>
        @else
        <p>No expenses in this period.</p>
        @endif
    </div>
    @endif

    @include('reports.partials.inventory-snapshot-print', ['snap' => $inventorySnapshot, 'showCost' => false, 'showLocations' => false, 'variant' => 'shop'])

    </div>{{-- /.grid --}}

    <div class="doc-footer">
        {{ config('tenant.name') }} — {{ $shop->name ?? '' }} · Generated {{ now()->format('d M Y H:i') }}
    </div>

    <div class="no-print" style="text-align:center;margin-top:24px">
        <button class="print-btn" onclick="window.print()">Print / Save as PDF</button>
        <div style="margin-top:10px;font-size:13px;color:#000">Use your browser's Print function to save as PDF</div>
    </div>

</div>
</body>
</html>
