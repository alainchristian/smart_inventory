<?php

namespace App\Livewire\Inventory;

use App\Enums\DispositionType;
use App\Models\DamagedGood;
use App\Models\Shop;
use App\Services\Inventory\DamageDecisions;
use App\Services\Inventory\DamagedDecisionService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Returned items waiting for a decision: one row per product, shop and
 * condition (several returns add up into one record, see DamagedGoodsLedger).
 * Decided in one step, split across outcomes (DamagedDecisionService).
 * Owners see every shop; a shop manager sees their own shop only.
 */
class ReturnedItems extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'waiting';          // waiting | follow (at repair, open supplier claims) | decided

    #[Url(as: 'shop')]
    public string $shopFilter = 'all';

    #[Url]
    public string $condition = 'all';        // all | good | damaged | repaired

    #[Url(as: 'q')]
    public string $search = '';

    // Decision sheet
    public ?int $decidingId = null;
    public array $parts = [];
    public $clearancePrice = '';
    public string $note = '';
    public string $supplier = '';
    /** The outcome that takes whatever the others leave (like cash at checkout). */
    public string $balancer = '';

    // Follow-up sheet (back from repair / settle a supplier claim)
    public ?int $followId = null;
    public string $claimResult = 'credited';   // credited | replaced | rejected
    public $followAmount = '';
    public $followPieces = '';
    public string $followNote = '';

    public function mount(): void
    {
        $u = auth()->user();
        abort_unless($u && ($u->isOwner() || $u->isAdmin() || $u->isShopManager()), 403);
        if (! in_array($this->tab, ['waiting', 'follow', 'decided'], true)) {
            $this->tab = 'waiting';
        }
    }

    public function updatingSearch(): void     { $this->resetPage(); }
    public function updatingShopFilter(): void { $this->resetPage(); }
    public function updatingCondition(): void  { $this->resetPage(); }
    public function updatingTab(): void        { $this->resetPage(); }

    public function getIsOwnerProperty(): bool
    {
        $u = auth()->user();

        return $u->isOwner() || $u->isAdmin();
    }

    /** A shop manager is always held to their own shop, whatever the filter says. */
    private function shopScope(): ?int
    {
        if (! $this->isOwner) {
            return (int) auth()->user()->location_id;
        }

        return $this->shopFilter !== 'all' && ctype_digit($this->shopFilter) ? (int) $this->shopFilter : null;
    }

    private function base()
    {
        return DamagedGood::query()
            ->where('source_type', 'return')
            ->where('location_type', 'shop')
            ->when($this->shopScope(), fn ($q, $id) => $q->where('location_id', $id));
    }

    public function alertDays(): int
    {
        return app(SettingsService::class)->returnedItemsAlertDays();
    }

    // ── Decide ────────────────────────────────────────────────────────

    public function openDecide(int $id): void
    {
        $record = $this->base()->with('product')->findOrFail($id);
        abort_unless(app(DamageDecisions::class)->canDecide(auth()->user(), $record), 403);
        if (! $record->isPending()) {
            $this->dispatch('notification', ['type' => 'error', 'message' => 'This has already been decided.']);

            return;
        }
        $this->decidingId = $record->id;
        $this->parts = array_fill_keys(DamagedDecisionService::OUTCOMES, '');
        // Good pieces usually go back in stock: start there, the seller changes it
        $this->balancer = $record->condition === 'damaged' ? 'write_off' : 'recover';
        $this->parts[$this->balancer] = (string) $record->quantity_damaged;
        $this->clearancePrice = '';
        $this->note = '';
        $this->supplier = (string) ($record->supplier_name ?: $record->product?->supplier);
        $this->resetErrorBag();
    }

    /**
     * Keep the split adding up, like the checkout's payment channels: changing
     * one outcome moves the difference into (or out of) the balancing outcome.
     * Editing the balancing outcome itself leaves the rest waiting.
     */
    public function updatedParts($value, $key): void
    {
        $record = $this->decidingId ? DamagedGood::find($this->decidingId) : null;
        if (! $record || ! array_key_exists($key, $this->parts)) {
            return;
        }
        $total = (int) $record->quantity_damaged;
        $num   = fn ($v) => max(0, (int) str_replace(',', '', (string) $v));
        $v     = min($num($value), $total);

        $others = 0;
        foreach ($this->parts as $k => $p) {
            if ($k !== $key && $k !== $this->balancer) {
                $others += $num($p);
            }
        }

        if ($key === $this->balancer) {
            $this->parts[$key] = $this->show(min($v, max(0, $total - $others)));

            return;
        }
        $v = min($v, max(0, $total - $others));
        $this->parts[$key] = $this->show($v);
        $this->parts[$this->balancer] = $this->show($total - $others - $v);
    }

    private function show(int $n): string
    {
        return $n > 0 ? (string) $n : '';
    }

    public function closeDecide(): void
    {
        $this->decidingId = null;
        $this->parts = [];
        $this->resetErrorBag();
    }

    public function saveDecision(): void
    {
        if (! $this->decidingId) {
            return;
        }
        $this->validate([
            'parts.*'        => 'nullable|integer|min:0',
            'clearancePrice' => 'nullable|integer|min:0',
            'note'           => 'nullable|string|max:1000',
        ], ['parts.*.integer' => 'Whole pieces only.', 'parts.*.min' => 'Whole pieces only.']);

        $record = $this->base()->findOrFail($this->decidingId);
        $parts = collect($this->parts)->map(fn ($v) => (int) $v)->filter()->all();
        try {
            $done = app(DamagedDecisionService::class)->decide(
                $record, $parts, auth()->user(),
                $this->clearancePrice !== '' ? (int) $this->clearancePrice : null,
                trim($this->note) ?: null,
                trim($this->supplier) ?: null
            );
        } catch (\DomainException $e) {
            $this->addError('parts', $e->getMessage());

            return;
        }

        $left = (int) $record->fresh()->quantity_damaged;
        $text = collect($done)->map(fn ($n, $k) => "{$n} " . DamagedDecisionService::LABELS[$k])->implode(', ');
        $this->dispatch('notification', ['type' => 'success', 'message' => ucfirst($text)
            . ($left > 0 && $record->fresh()->isPending() ? ". {$left} still waiting." : '.')]);
        $this->closeDecide();
    }

    // ── Follow up: back from repair, supplier claims ──────────────────

    public function openFollow(int $id): void
    {
        $record = $this->base()->findOrFail($id);
        abort_unless($record->isAtRepair() || ($record->hasOpenClaim() && $this->isOwner), 403);
        $this->followId = $record->id;
        $this->claimResult = 'credited';
        $this->followAmount = '';
        $this->followPieces = '';
        $this->followNote = '';
        $this->resetErrorBag();
    }

    public function closeFollow(): void
    {
        $this->followId = null;
        $this->resetErrorBag();
    }

    public function saveFollow(): void
    {
        if (! $this->followId) {
            return;
        }
        $this->validate([
            'followAmount' => 'nullable|integer|min:0',
            'followPieces' => 'nullable|integer|min:0',
            'followNote'   => 'nullable|string|max:1000',
            'claimResult'  => 'in:credited,replaced,rejected',
        ]);
        $record  = $this->base()->findOrFail($this->followId);
        $service = app(DamagedDecisionService::class);
        try {
            if ($record->isAtRepair()) {
                $service->backFromRepair($record, auth()->user(),
                    $this->followAmount !== '' ? (int) $this->followAmount : null, trim($this->followNote) ?: null);
                $msg = "{$record->quantity_damaged} back from repair: they wait for a decision again.";
            } else {
                $service->settleClaim($record, $this->claimResult, auth()->user(),
                    (int) $this->followAmount, (int) $this->followPieces, trim($this->followNote) ?: null);
                $msg = match ($this->claimResult) {
                    'credited' => 'Supplier credit recorded.',
                    'replaced' => 'Replaced pieces are back in stock.',
                    default    => 'Claim closed as rejected.',
                };
            }
        } catch (\DomainException $e) {
            $this->addError('follow', $e->getMessage());

            return;
        }
        $this->dispatch('notification', ['type' => 'success', 'message' => $msg]);
        $this->closeFollow();
    }

    // ── Data ──────────────────────────────────────────────────────────

    private function stats(): array
    {
        $month = business_today()->startOfMonth()->utc();
        $old   = now()->subDays($this->alertDays());

        $c = $this->base()->toBase()->selectRaw("
            COUNT(*) FILTER (WHERE disposition = 'pending' AND quantity_damaged > 0)                    AS waiting,
            COALESCE(SUM(quantity_damaged) FILTER (WHERE disposition = 'pending'), 0)                   AS waiting_pieces,
            COALESCE(SUM(estimated_loss) FILTER (WHERE disposition = 'pending'), 0)                     AS waiting_value,
            COALESCE(SUM(quantity_damaged) FILTER (WHERE disposition = 'pending' AND condition IN ('good','repaired')), 0)    AS waiting_good,
            COALESCE(SUM(quantity_damaged) FILTER (WHERE disposition = 'pending' AND condition = 'damaged'), 0) AS waiting_damaged,
            MIN(recorded_at) FILTER (WHERE disposition = 'pending' AND quantity_damaged > 0)            AS oldest,
            COUNT(*) FILTER (WHERE disposition = 'pending' AND quantity_damaged > 0 AND recorded_at < ?) AS overdue,
            COALESCE(SUM(pieces_recovered) FILTER (WHERE recovered_at >= ?), 0)                         AS back_pieces,
            COALESCE(SUM(loss_recovered) FILTER (WHERE recovered_at >= ?), 0)                           AS back_value,
            COALESCE(SUM(quantity_damaged) FILTER (WHERE disposition = 'discount_sale' AND disposition_decided_at >= ?), 0) AS sold_pieces,
            COALESCE(SUM(quantity_damaged) FILTER (WHERE disposition NOT IN ('pending','restocked','discount_sale') AND disposition_decided_at >= ?), 0) AS lost_pieces,
            COALESCE(SUM(estimated_loss) FILTER (WHERE disposition NOT IN ('pending','restocked','discount_sale') AND disposition_decided_at >= ?), 0) AS lost_value
        ", [$old, $month, $month, $month, $month, $month])->first();

        $s = collect((array) $c)->except('oldest')->map(fn ($v) => (int) $v)->all();
        $s['follow'] = (int) $this->base()->where(fn ($w) => $w
            ->where(fn ($r) => $r->where('disposition', DispositionType::REPAIR)->whereNull('repair_returned_at'))
            ->orWhere(fn ($c) => $c->where('disposition', DispositionType::RETURN_TO_SUPPLIER)->where('claim_status', 'open')))->count();
        $s['oldest_days'] = $c->oldest ? (int) floor(abs(now()->diffInDays($c->oldest))) : null;

        return $s;
    }

    public function render()
    {
        $q = $this->base()->with(['product:id,name,sku,items_per_box', 'dispositionDecidedBy:id,name', 'recoveredBy:id,name', 'stockReturn:id,return_number,status'])
            ->when($this->condition !== 'all', fn ($q) => $q->where('condition', $this->condition))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . addcslashes(trim($this->search), '%_\\') . '%';
                $q->whereHas('product', fn ($p) => $p->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term));
            });

        if ($this->tab === 'waiting') {
            $q->where('disposition', DispositionType::PENDING)->where('quantity_damaged', '>', 0)->orderBy('recorded_at');
        } elseif ($this->tab === 'follow') {
            $q->where(fn ($w) => $w->where(fn ($r) => $r->where('disposition', DispositionType::REPAIR)->whereNull('repair_returned_at'))
                    ->orWhere(fn ($c) => $c->where('disposition', DispositionType::RETURN_TO_SUPPLIER)->where('claim_status', 'open')))
                ->orderBy('disposition_decided_at');
        } else {
            $q->where(fn ($w) => $w->where('disposition', '!=', DispositionType::PENDING)->orWhere('pieces_recovered', '>', 0))
                ->orderByRaw('GREATEST(COALESCE(disposition_decided_at, recorded_at), COALESCE(recovered_at, recorded_at)) DESC');
        }
        $records = $q->paginate(20);

        // Which returns fed each record (aggregated: one record, several returns)
        $sources = DB::table('damaged_good_sources as s')
            ->leftJoin('returns as r', 'r.id', '=', 's.source_id')
            ->whereIn('s.damaged_good_id', $records->getCollection()->map(fn ($r) => $r->split_from_id ?: $r->id)->unique())
            ->orderBy('s.id')
            ->get(['s.damaged_good_id', 's.quantity', 's.value', 's.recorded_at', 's.note', 'r.return_number', 'r.customer_name'])
            ->groupBy('damaged_good_id');

        $deciding = $this->decidingId ? DamagedGood::with('product')->find($this->decidingId) : null;
        $following = $this->followId ? DamagedGood::with('product')->find($this->followId) : null;

        // Photos of each record on this page (through the return lines that fed it)
        $photos = [];
        foreach ($records as $r) {
            $photos[$r->id] = $r->photoIds();
        }
        if ($deciding && ! isset($photos[$deciding->id])) {
            $photos[$deciding->id] = $deciding->photoIds();
        }
        $sendable = $deciding && $deciding->condition !== 'damaged'
            && (bool) Shop::whereKey($deciding->location_id)->value('default_warehouse_id');

        return view('livewire.inventory.returned-items', [
            'records'  => $records,
            'sources'  => $sources,
            'stats'    => $this->stats(),
            'shops'    => Shop::orderBy('name')->pluck('name', 'id'),
            'deciding' => $deciding,
            'decidingSources' => $deciding ? DB::table('damaged_good_sources as s')->leftJoin('returns as r', 'r.id', '=', 's.source_id')
                ->where('s.damaged_good_id', $deciding->id)->orderBy('s.id')
                ->get(['s.quantity', 's.value', 's.recorded_at', 's.note', 'r.return_number', 'r.customer_name']) : collect(),
            'managerOnly' => $deciding ? ! $this->isOwner : false,
            'alertDays'   => $this->alertDays(),
            'following'   => $following,
            'photos'      => $photos,
            'sendable'    => $sendable,
        ]);
    }
}
