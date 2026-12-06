{{-- MoMo & bank balances the shop can't see (Owner\Finance\ChannelBalances). Prefix cb- --}}
<div class="cb-page" style="font-family:var(--font)">
<style>
.cb-page { padding:0 0 80px }
.cb-head { margin-bottom:20px }
.cb-title { font-size:22px;font-weight:800;color:var(--text);margin:0 0 4px }
.cb-sub { font-size:13px;color:var(--text-dim);margin:0;max-width:760px;line-height:1.5 }
.cb-grid { display:grid;grid-template-columns:minmax(0,380px) minmax(0,1fr);gap:16px;align-items:start }
.cb-card { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);min-width:0;margin-bottom:16px }
.cb-card-head { padding:14px 18px;border-bottom:1px solid var(--border) }
.cb-card-title { font-size:13px;font-weight:700;color:var(--text);margin:0 }
.cb-card-sub { font-size:12px;color:var(--text-dim);margin-top:2px }
.cb-body { padding:16px 18px }
.cb-field { margin-bottom:14px;min-width:0 }
.cb-label { display:block;font-size:12px;font-weight:700;color:var(--text-sub);margin-bottom:6px }
.cb-input { width:100%;padding:9px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:14px;background:var(--surface);color:var(--text);outline:none;box-sizing:border-box;font-family:var(--font);min-width:0 }
.cb-input:focus { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim) }
.cb-seg { display:flex;gap:4px;flex-wrap:wrap }
.cb-seg button { padding:7px 12px;border-radius:8px;border:1.5px solid var(--border);background:var(--surface);color:var(--text-dim);font:600 12px var(--font);cursor:pointer }
.cb-seg button.active { background:var(--accent);border-color:var(--accent);color:#fff }
.cb-hint { font-size:12px;color:var(--text-dim);line-height:1.5;margin-top:5px }
.cb-error { font-size:11px;color:var(--red);margin-top:4px }
.cb-btn { width:100%;padding:11px;border:none;border-radius:10px;background:var(--accent);color:#fff;font:700 14px var(--font);cursor:pointer;box-shadow:0 3px 10px rgba(59,111,212,.25) }
.cb-btn:hover { opacity:.9 }
.cb-scroll { overflow-x:auto }
.cb-table { width:100%;border-collapse:collapse;min-width:560px }
.cb-table thead tr { border-bottom:2px solid var(--border) }
.cb-table th { padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);white-space:nowrap }
.cb-table td { padding:11px 16px;font-size:13px;color:var(--text-sub);white-space:nowrap;vertical-align:middle }
.cb-table tbody tr { border-bottom:1px solid var(--border) }
.cb-table tbody tr:last-child { border-bottom:none }
.cb-r { text-align:right !important }
.cb-num { font:700 13px var(--mono);color:var(--text) }
.cb-dim { font-size:12px;color:var(--text-dim) }
.cb-pill { display:inline-flex;padding:3px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap }
.cb-link { background:none;border:none;color:var(--text-dim);font:600 12px var(--font);cursor:pointer;padding:4px 6px }
.cb-link:hover { color:var(--red) }
.cb-confirm { background:rgba(217,119,6,.05) }
.cb-confirm td { padding:12px 16px }
.cb-confirm-row { display:flex;gap:8px;align-items:center;flex-wrap:wrap }
.cb-confirm-row input { flex:1;min-width:180px;padding:7px 10px;border:1.5px solid var(--border);border-radius:8px;font:13px var(--font);background:var(--surface);color:var(--text) }
.cb-yes { padding:6px 14px;background:var(--amber);color:#fff;border:none;border-radius:8px;font:700 12px var(--font);cursor:pointer }
.cb-no { padding:6px 12px;background:transparent;border:1.5px solid var(--border);color:var(--text-sub);border-radius:8px;font:600 12px var(--font);cursor:pointer }
.cb-empty { padding:36px 18px;text-align:center;font-size:13px;color:var(--text-dim) }
@media (max-width:900px) { .cb-grid { grid-template-columns:minmax(0,1fr) } }
@media (max-width:640px) { .cb-input { font-size:16px } .cb-body, .cb-card-head { padding-left:12px;padding-right:12px } }
</style>

<div class="cb-head m-page-head">
    <h1 class="cb-title m-dup-title">MoMo &amp; bank balances</h1>
    <p class="cb-sub">The Daily Report follows MoMo and bank money from one day to the next. Tell it the real balance now and then, and what you took out yourself, so any gap between what the shop expects and what is really there can be traced.</p>
</div>

<div class="cb-grid">
    {{-- Form --}}
    <div>
        <form class="cb-card" wire:submit.prevent="save">
            <div class="cb-card-head"><h2 class="cb-card-title">Add an entry</h2></div>
            <div class="cb-body">
                <div class="cb-field">
                    <label class="cb-label" for="cb-shop">Shop</label>
                    <select id="cb-shop" class="cb-input" wire:model="shopId">
                        @foreach($this->shops as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                    @error('shopId')<div class="cb-error">{{ $message }}</div>@enderror
                </div>
                <div class="cb-field">
                    <span class="cb-label">Channel</span>
                    <div class="cb-seg">
                        @foreach(\App\Models\ChannelBalanceEntry::CHANNELS as $key => $label)
                            <button type="button" class="{{ $channel === $key ? 'active' : '' }}" wire:click="$set('channel','{{ $key }}')">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="cb-field">
                    <span class="cb-label">What happened</span>
                    <div class="cb-seg">
                        @foreach(\App\Models\ChannelBalanceEntry::KINDS as $key => $label)
                            <button type="button" class="{{ $kind === $key ? 'active' : '' }}" wire:click="$set('kind','{{ $key }}')">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div class="cb-hint">
                        @if($kind === 'count') The balance shown by the MoMo app or the bank statement at the end of that day.
                        @elseif($kind === 'owner_withdrawal') Money you took out of this account yourself, which the shop didn't record.
                        @else A fee, a reversal or a correction. Use a minus sign to take money off. @endif
                    </div>
                </div>
                <div class="cb-field">
                    <label class="cb-label" for="cb-date">{{ $kind === 'count' ? 'Balance at the end of' : 'Date' }}</label>
                    <input id="cb-date" type="date" class="cb-input" wire:model="entryDate" max="{{ business_today()->toDateString() }}">
                    @error('entryDate')<div class="cb-error">{{ $message }}</div>@enderror
                </div>
                <div class="cb-field">
                    <label class="cb-label" for="cb-amount">{{ $kind === 'count' ? 'Balance' : 'Amount' }} (RWF)</label>
                    @if($kind === 'adjustment')
                        <x-number-input id="cb-amount" class="cb-input" wire:model="amount" signed placeholder="0" />
                    @else
                        <x-money-input id="cb-amount" class="cb-input" wire:model="amount" placeholder="0" />
                    @endif
                    @error('amount')<div class="cb-error">{{ $message }}</div>@enderror
                </div>
                <div class="cb-field">
                    <label class="cb-label" for="cb-note">Note <span style="font-weight:500;color:var(--text-dim)">(optional)</span></label>
                    <input id="cb-note" type="text" class="cb-input" wire:model="note" maxlength="500" placeholder="e.g. Statement of 31 Dec, school fees">
                </div>
                <button type="submit" class="cb-btn" wire:loading.attr="disabled" wire:target="save">Save entry</button>
            </div>
        </form>
    </div>

    <div>
        {{-- Last confirmed balances --}}
        <div class="cb-card">
            <div class="cb-card-head">
                <h2 class="cb-card-title">Last real balance</h2>
                <div class="cb-card-sub">The Daily Report starts from these.</div>
            </div>
            <div class="cb-scroll">
                <table class="cb-table" style="min-width:420px">
                    <thead><tr><th>Shop</th><th class="cb-r">Mobile money</th><th class="cb-r">Bank / card</th></tr></thead>
                    <tbody>
                        @foreach($this->shops as $s)
                            <tr>
                                <td style="font-weight:600;color:var(--text)">{{ $s->name }}</td>
                                @foreach(['momo','bank'] as $ch)
                                    @php $c = $this->lastCounts[$s->id][$ch] ?? null; @endphp
                                    <td class="cb-r">
                                        @if($c)<span class="cb-num">{{ number_format($c['amount']) }}</span> <span class="cb-dim">on {{ \Carbon\Carbon::parse($c['date'])->format('d M Y') }}</span>
                                        @else<span class="cb-dim">Not recorded</span>@endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Entries --}}
        <div class="cb-card">
            <div class="cb-card-head"><h2 class="cb-card-title">Recent entries</h2></div>
            @if($this->entries->isEmpty())
                <div class="cb-empty">Nothing recorded yet.</div>
            @else
            <div class="cb-scroll">
                <table class="cb-table">
                    <thead><tr><th>Date</th><th>Shop</th><th>Channel</th><th>What</th><th class="cb-r">Amount</th><th>Note</th><th></th></tr></thead>
                    <tbody>
                        @foreach($this->entries as $e)
                            <tr wire:key="cbe-{{ $e->id }}">
                                <td>{{ $e->entry_date->format('d M Y') }}</td>
                                <td>{{ $e->shop?->name }}</td>
                                <td>{{ \App\Models\ChannelBalanceEntry::CHANNELS[$e->channel] ?? $e->channel }}</td>
                                <td>
                                    @php $tone = $e->kind === 'count' ? ['accent', 'accent'] : ($e->kind === 'owner_withdrawal' ? ['amber', 'amber'] : ['violet', 'violet']); @endphp
                                    <span class="cb-pill" style="background:var(--{{ $tone[0] }}-dim);color:var(--{{ $tone[1] }})">{{ \App\Models\ChannelBalanceEntry::KINDS[$e->kind] ?? $e->kind }}</span>
                                </td>
                                <td class="cb-r"><span class="cb-num">{{ $e->kind === 'owner_withdrawal' ? '−' : ($e->amount > 0 && $e->kind === 'adjustment' ? '+' : '') }}{{ number_format($e->amount) }}</span></td>
                                <td class="cb-dim" style="max-width:220px;overflow:hidden;text-overflow:ellipsis" title="{{ $e->note }}">{{ $e->note ?: '—' }}</td>
                                <td class="cb-r"><button type="button" class="cb-link" wire:click="askRemove({{ $e->id }})">Remove</button></td>
                            </tr>
                            @if($confirmRemoveId === $e->id)
                                <tr class="cb-confirm" wire:key="cbc-{{ $e->id }}">
                                    <td colspan="7">
                                        <div class="cb-confirm-row">
                                            <input type="text" wire:model="removeReason" placeholder="Why are you removing it?" maxlength="300" wire:keydown.enter="remove">
                                            <button type="button" class="cb-yes" wire:click="remove">Remove</button>
                                            <button type="button" class="cb-no" wire:click="cancelRemove">Keep</button>
                                        </div>
                                        @error('removeReason')<div class="cb-error">{{ $message }}</div>@enderror
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>
</div>
</div>
