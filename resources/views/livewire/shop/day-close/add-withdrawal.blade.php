<div>
@include('livewire.shop.day-close.partials.entry-rows-styles')

@php
    $cols = implode(' ', array_filter([
        $showReason ? '100px' : 'minmax(100px,1fr)', '120px',
        $showReason ? 'minmax(160px,1fr)' : null,
        $showReference ? '150px' : null,
        '32px',
    ]));
    $min = 268 + ($showReason ? 168 : 0) + ($showReference ? 158 : 0);
@endphp
<form wire:submit="saveWithdrawals" novalidate class="rw-form {{ $inDrawer ? 'rw-in-drawer' : '' }} {{ $showReason || $showReference ? 'rw-extra' : '' }}"
      style="--rw-cols:{{ $cols }};--rw-min:{{ $min }}px"
      x-on:row-added.window="setTimeout(() => { const m = $el.querySelector('.rw-main'); m.scrollTop = m.scrollHeight }, 60)"
      x-on:rows-invalid.window="setTimeout(() => $el.querySelector('[data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    <div class="rw-main">
    @include('livewire.shop.day-close.partials.entry-rows-columns', ['toggles' => [
        ['showReason', $showReason, 'reason', 'reason'],
        ['showReference', $showReference, 'MoMo reference', 'phone'],
    ]])

    <div class="rw-scroll">
    <div class="rw-inner">
    <div class="rw-labels" aria-hidden="true">
        <span>Type</span><span style="text-align:right">Amount (RWF)</span>
        @if ($showReason) <span>Reason</span> @endif
        @if ($showReference) <span>MoMo reference</span> @endif
        <span></span>
    </div>

    @foreach ($rows as $key => $row)
        <div class="rw-record" wire:key="row-{{ $key }}">
            <div class="rw-line">
                <div class="rw-field">
                    <select wire:model.live="rows.{{ $key }}.method" aria-label="Type" class="rw-input">
                        <option value="cash">Cash</option>
                        <option value="mobile_money">MoMo</option>
                    </select>
                </div>
                <div class="rw-field">
                    <x-money-input wire:model.live.debounce.400ms="rows.{{ $key }}.amount" placeholder="Amount" aria-label="Amount"
                                   class="rw-input {{ $errors->has('rows.'.$key.'.amount') ? 'bad' : '' }}" />
                </div>
                @if ($showReason)
                    <div class="rw-field" wire:key="reason-{{ $key }}">
                        <input type="text" wire:model.live.debounce.400ms="rows.{{ $key }}.reason" placeholder="Reason, e.g. school fees" aria-label="Reason"
                               class="rw-input {{ $errors->has("rows.$key.reason") ? 'bad' : '' }}">
                    </div>
                @endif
                @if ($showReference)
                    <div class="rw-field" wire:key="reference-{{ $key }}">
                        <input type="text" wire:model="rows.{{ $key }}.momoReference" aria-label="MoMo reference" class="rw-input"
                               placeholder="{{ $row['method'] === 'mobile_money' ? 'Transaction ID (optional)' : '—' }}"
                               @disabled($row['method'] !== 'mobile_money')>
                    </div>
                @endif
                <div class="rw-xcell">
                    @if (count($rows) > 1)
                        <button type="button" class="rw-x" wire:click="removeRow('{{ $key }}')" aria-label="Remove withdrawal {{ $loop->iteration }}" title="Remove">
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    @endif
                </div>
            </div>
            @foreach (['amount', 'reason', 'momoReference'] as $field)
                @error("rows.$key.$field") <div class="rw-error" data-error>{{ $message }}</div> @enderror
            @endforeach
        </div>
    @endforeach

    </div>
    </div>

    </div>

    @php
        $cash = collect($rows)->where('method', 'cash')->sum(fn ($r) => (int) $r['amount']);
        $momo = collect($rows)->where('method', 'mobile_money')->sum(fn ($r) => (int) $r['amount']);
        $cashLeft = $summary['expected_cash'] - $cash;
        $momoLeft = $summary['momo_available'] - $momo;
    @endphp
    <div class="rw-foot">
        @include('livewire.shop.day-close.partials.entry-rows-add', ['canAdd' => $this->canAddRow(), 'count' => count($rows)])
        <div class="rw-sum">
            @if ($this->filledCount() > 1)
                <div><span>Total of {{ $this->filledCount() }} withdrawals</span><b>{{ number_format($cash + $momo) }} RWF</b></div>
            @endif
            <div><span>Cash left in drawer</span><b style="{{ $cashLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($cashLeft) }} RWF</b></div>
            <div><span>MoMo left</span><b style="{{ $momoLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($momoLeft) }} RWF</b></div>
        </div>
        @include('livewire.shop.day-close.partials.entry-rows-footer', ['save' => 'saveWithdrawals', 'one' => 'withdrawal', 'many' => 'withdrawals', 'count' => $this->filledCount()])
    </div>
</form>
</div>
