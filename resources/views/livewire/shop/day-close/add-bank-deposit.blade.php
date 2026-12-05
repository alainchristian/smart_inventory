<div>
@include('livewire.shop.day-close.partials.entry-rows-styles')

@php
    $cols = implode(' ', array_filter([
        $showSlip || $showNotes ? '140px' : 'minmax(140px,1fr)', '120px',
        $showSlip ? ($showNotes ? '140px' : 'minmax(140px,1fr)') : null,
        $showNotes ? 'minmax(150px,1fr)' : null,
        '32px',
    ]));
    $min = 308 + ($showSlip ? 148 : 0) + ($showNotes ? 158 : 0);
@endphp
<form wire:submit="saveDeposits" novalidate class="rw-form {{ $inDrawer ? 'rw-in-drawer' : '' }} {{ $showSlip || $showNotes ? 'rw-extra' : '' }}"
      style="--rw-cols:{{ $cols }};--rw-min:{{ $min }}px"
      x-on:row-added.window="setTimeout(() => { const m = $el.querySelector('.rw-main'); m.scrollTop = m.scrollHeight }, 60)"
      x-on:rows-invalid.window="setTimeout(() => $el.querySelector('[data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    <div class="rw-main">
    @include('livewire.shop.day-close.partials.entry-rows-columns', ['toggles' => [
        ['showSlip', $showSlip, 'slip / reference', 'hash'],
        ['showNotes', $showNotes, 'notes', 'note'],
    ]])

    <div class="rw-scroll">
    <div class="rw-inner">
    <div class="rw-labels" aria-hidden="true">
        <span>Type</span><span style="text-align:right">Amount (RWF)</span>
        @if ($showSlip) <span>Slip / reference</span> @endif
        @if ($showNotes) <span>Notes</span> @endif
        <span></span>
    </div>

    @foreach ($rows as $key => $row)
        <div class="rw-record" wire:key="row-{{ $key }}">
            <div class="rw-line">
                <div class="rw-field">
                    <select wire:model.live="rows.{{ $key }}.source" aria-label="Deposit from" class="rw-input">
                        <option value="cash">Cash drawer</option>
                        <option value="mobile_money">Mobile money</option>
                    </select>
                </div>
                <div class="rw-field">
                    <x-money-input wire:model.live.debounce.400ms="rows.{{ $key }}.amount" placeholder="Amount" aria-label="Amount"
                                   class="rw-input {{ $errors->has('rows.'.$key.'.amount') ? 'bad' : '' }}" />
                </div>
                @if ($showSlip)
                    <div class="rw-field" wire:key="slip-{{ $key }}">
                        <input type="text" wire:model="rows.{{ $key }}.bankReference" placeholder="Slip number (optional)" aria-label="Bank slip or reference" class="rw-input">
                    </div>
                @endif
                @if ($showNotes)
                    <div class="rw-field" wire:key="notes-{{ $key }}">
                        <input type="text" wire:model="rows.{{ $key }}.notes" placeholder="Bank, branch… (optional)" aria-label="Notes" class="rw-input">
                    </div>
                @endif
                <div class="rw-xcell">
                    @if (count($rows) > 1)
                        <button type="button" class="rw-x" wire:click="removeRow('{{ $key }}')" aria-label="Remove deposit {{ $loop->iteration }}" title="Remove">
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    @endif
                </div>
            </div>
            @foreach (['amount', 'bankReference', 'notes'] as $field)
                @error("rows.$key.$field") <div class="rw-error" data-error>{{ $message }}</div> @enderror
            @endforeach
        </div>
    @endforeach

    </div>
    </div>

    </div>

    @php
        $cash = collect($rows)->where('source', 'cash')->sum(fn ($r) => (int) $r['amount']);
        $momo = collect($rows)->where('source', 'mobile_money')->sum(fn ($r) => (int) $r['amount']);
        $cashLeft = $summary['expected_cash'] - $cash;
        $momoLeft = $summary['momo_available'] - $momo;
    @endphp
    <div class="rw-foot">
        @include('livewire.shop.day-close.partials.entry-rows-add', ['canAdd' => $this->canAddRow(), 'count' => count($rows)])
        <div class="rw-sum">
            @if ($this->filledCount() > 1)
                <div><span>Total of {{ $this->filledCount() }} deposits</span><b>{{ number_format($cash + $momo) }} RWF</b></div>
            @endif
            <div><span>Cash left in drawer</span><b style="{{ $cashLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($cashLeft) }} RWF</b></div>
            <div><span>MoMo left</span><b style="{{ $momoLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($momoLeft) }} RWF</b></div>
        </div>
        @include('livewire.shop.day-close.partials.entry-rows-footer', ['save' => 'saveDeposits', 'one' => 'deposit', 'many' => 'deposits', 'count' => $this->filledCount()])
    </div>
</form>
</div>
