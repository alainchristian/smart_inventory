<div>
@include('livewire.shop.day-close.partials.entry-rows-styles')

@php
    $cols = implode(' ', array_filter([
        $showReason ? '100px' : 'minmax(100px,1fr)', '120px',
        $showReason ? 'minmax(160px,1fr)' : null,
        $showReference ? '150px' : null,
        '64px',
    ]));
    $min = 296 + ($showReason ? 166 : 0) + ($showReference ? 156 : 0);
@endphp
<form wire:submit="saveWithdrawals" novalidate class="rw-form {{ $inDrawer ? 'rw-in-drawer' : '' }} {{ $showReason || $showReference ? 'rw-extra' : '' }}"
      style="--rw-cols:{{ $cols }};--rw-min:{{ $min }}px"
      x-data="{
          // Done here, not on the server: a request on focus would swallow the
          // digits typed while it was on its way
          fillReason(key) {
              const row = $wire.rows[key];
              if (! row || (row.reason || '').trim() !== '') return;
              const part = Object.fromEntries(new Intl.DateTimeFormat('en-US', {
                  timeZone: {{ \Illuminate\Support\Js::from(config('tenant.timezone')) }}, year: 'numeric', month: 'short',
                  day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
              }).formatToParts(new Date()).map(p => [p.type, p.value]));
              row.reason = row.autoReason = `{{ $this::DEFAULT_REASON }} ${part.day} ${part.month} ${part.year} ${part.hour}:${part.minute}`;
          },
      }"
      x-on:row-added.window="setTimeout(() => { const m = $el.querySelector('.rw-main'); m.scrollTop = m.scrollHeight; m.querySelector('.rw-scroll').scrollLeft = 0 }, 60)"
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

    @php $canAdd = $this->canAddRow(); @endphp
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
                                   x-on:focus="fillReason('{{ $key }}')"
                                   class="rw-input {{ $errors->has('rows.'.$key.'.amount') ? 'bad' : '' }}" />
                </div>
                @if ($showReason)
                    <div class="rw-field" wire:key="reason-{{ $key }}">
                        <input type="text" wire:model.live.debounce.400ms="rows.{{ $key }}.reason" placeholder="Reason, e.g. school fees" aria-label="Reason" x-on:focus="$el.select()"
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
                @include('livewire.shop.day-close.partials.entry-rows-actions', [
                    'key' => $key, 'label' => 'withdrawal ' . $loop->iteration, 'count' => count($rows),
                    'last' => $loop->last, 'canAdd' => $canAdd,
                ])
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
