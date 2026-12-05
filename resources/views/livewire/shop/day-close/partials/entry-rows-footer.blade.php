{{-- Cancel + Save under a several-entries form. Expects $save (method), $one, $many, $inDrawer, $count --}}
<div class="rw-actions">
    @if ($inDrawer)
        <button type="button" class="rw-btn rw-btn-ghost" @click="$dispatch('dc-record-close')">Cancel</button>
    @endif
    <button type="submit" class="rw-btn rw-btn-primary" wire:loading.attr="disabled" wire:target="{{ $save }}">
        <span wire:loading.remove wire:target="{{ $save }}">{{ $count > 1 ? "Save $count $many" : "Save $one" }}</span>
        <span wire:loading.flex wire:target="{{ $save }}" style="display:none;align-items:center;gap:6px">
            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" style="animation:rw-spin 1s linear infinite"><path d="M21 12a9 9 0 11-6.219-8.56"/></svg>
            Saving…
        </span>
    </button>
</div>
