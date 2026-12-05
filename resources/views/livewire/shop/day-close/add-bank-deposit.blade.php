<div>
@include('livewire.shop.day-close.partials.entry-rows-styles')

<form wire:submit="saveDeposits" novalidate class="rw-form"
      style="--rw-cols:140px 120px 140px minmax(150px,1fr) 32px;--rw-min:614px"
      x-on:rows-invalid.window="setTimeout(() => $el.querySelector('[data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    <div class="rw-scroll">
    <div class="rw-inner">
    <div class="rw-labels" aria-hidden="true">
        <span>Type</span><span style="text-align:right">Amount (RWF)</span><span>Slip / reference</span><span>Notes</span><span></span>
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
                <div class="rw-field">
                    <input type="text" wire:model="rows.{{ $key }}.bankReference" placeholder="Slip number (optional)" aria-label="Bank slip or reference" class="rw-input">
                </div>
                <div class="rw-field">
                    <input type="text" wire:model="rows.{{ $key }}.notes" placeholder="Bank, branch… (optional)" aria-label="Notes" class="rw-input">
                </div>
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

    @if (count($rows) < $this::MAX_ROWS)
        <button type="button" class="rw-new" wire:click="addRow" wire:loading.attr="disabled" wire:target="addRow">+ New</button>
    @endif

    @php
        $cash = collect($rows)->where('source', 'cash')->sum(fn ($r) => (int) $r['amount']);
        $momo = collect($rows)->where('source', 'mobile_money')->sum(fn ($r) => (int) $r['amount']);
        $cashLeft = $summary['expected_cash'] - $cash;
        $momoLeft = $summary['momo_available'] - $momo;
    @endphp
    <div class="rw-foot {{ $inDrawer ? 'stick' : '' }}">
        <div class="rw-sum">
            @if (count($rows) > 1)
                <div><span>Total of {{ count($rows) }} deposits</span><b>{{ number_format($cash + $momo) }} RWF</b></div>
            @endif
            <div><span>Cash left in drawer</span><b style="{{ $cashLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($cashLeft) }} RWF</b></div>
            <div><span>MoMo left</span><b style="{{ $momoLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($momoLeft) }} RWF</b></div>
        </div>
        @include('livewire.shop.day-close.partials.entry-rows-footer', ['save' => 'saveDeposits', 'one' => 'deposit', 'many' => 'deposits', 'count' => count($rows)])
    </div>
</form>
</div>
