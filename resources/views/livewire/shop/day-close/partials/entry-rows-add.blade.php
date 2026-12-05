{{-- "+ New", usable once every line is filled in. Expects $canAdd (bool) and $count --}}
<div class="rw-add">
    <button type="button" class="rw-new" wire:click="addRow" wire:loading.attr="disabled" wire:target="addRow" @disabled(! $canAdd)>+ New</button>
    @if (! $canAdd)
        <span class="rw-hint">
            {{ $count >= $this::MAX_ROWS ? 'That is the most for one save.' : 'Fill in the line above to add another.' }}
        </span>
    @endif
</div>
