<?php

namespace App\Livewire\Shop\DamagedGoods;

use App\Enums\DispositionType;
use App\Enums\LocationType;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\Shop;
use App\Models\Warehouse;
use App\Models\ActivityLog;
use Livewire\Component;
use Livewire\WithPagination;

class DamagedGoodsList extends Component
{
    use WithPagination;
    use \App\Livewire\Concerns\RequiresOpenSession;

    public ?int    $locationId   = null;
    public ?string $locationType = null; // stored as string ('shop'|'warehouse'|null)
    public string  $locationName = '';
    #[\Livewire\Attributes\Locked]
    public bool    $isOwner      = false;

    // Filters
    public string $dispositionFilter = 'all';
    public string $locationFilter    = 'all';
    public string $dateFrom          = '';
    public string $dateTo            = '';
    public string $search            = '';

    // Disposition decision modal
    public bool                $showDispositionModal  = false;
    public ?DamagedGood        $selectedDamagedGood   = null;
    public string              $dispositionDecision   = '';
    public string              $dispositionNotes      = '';
    public $clearancePrice = '';
    public $clearanceQty   = '';
    public $goodPieces     = '';

    // Manual record form
    public bool   $showRecordForm       = false;
    public string $recordProductSearch  = '';
    public ?int   $recordProductId      = null;
    public string $recordProductName    = '';
    public array  $recordProductResults = [];
    public bool   $showProductDropdown  = false;
    public string $recordQuantity       = '';
    public string $recordEstimatedLoss  = '';
    public string $recordDescription    = '';
    public string $recordLocationId     = ''; // for owner: selected location

    protected $queryString = [
        'dispositionFilter' => ['except' => 'all'],
        'locationFilter'    => ['except' => 'all'],
        'dateFrom'          => ['except' => ''],
        'dateTo'            => ['except' => ''],
        'search'            => ['except' => ''],
    ];

    public function mount(): void
    {
        $shopId = auth()->user()->location_id;
        if (!$this->checkSession($shopId)) {
            return;
        }

        $user = auth()->user();

        if (!$user->isShopManager() && !$user->isOwner() && !$user->isWarehouseManager()) {
            abort(403, 'You do not have permission to access damaged goods.');
        }

        $this->isOwner = $user->isOwner();

        if ($this->isOwner) {
            $this->locationId   = null;
            $this->locationType = null;
            $this->locationName = 'All Locations';
        } elseif ($user->isWarehouseManager()) {
            $this->locationId   = $user->location_id;
            $this->locationType = LocationType::WAREHOUSE->value;
            $warehouse = Warehouse::find($this->locationId);
            $this->locationName = $warehouse->name ?? 'Unknown Warehouse';
        } else {
            $this->locationId   = $user->location_id;
            $this->locationType = LocationType::SHOP->value;
            $shop = Shop::find($this->locationId);
            $this->locationName = $shop->name ?? 'Unknown Shop';
        }

        if (empty($this->dateFrom)) {
            $this->dateFrom = now()->subDays(30)->format('Y-m-d');
        }
        if (empty($this->dateTo)) {
            $this->dateTo = now()->format('Y-m-d');
        }
    }

    // ── Filter actions ──────────────────────────────────────────────────────────

    public function setDispositionFilter(string $value): void
    {
        $this->dispositionFilter = $value;
        $this->resetPage();
    }

    public function updatingSearch(): void       { $this->resetPage(); }
    public function updatingLocationFilter(): void { $this->resetPage(); }
    public function updatingDateFrom(): void     { $this->resetPage(); }
    public function updatingDateTo(): void       { $this->resetPage(); }

    public function resetFilters(): void
    {
        $this->dispositionFilter = 'all';
        $this->locationFilter    = 'all';
        $this->dateFrom          = now()->subDays(30)->format('Y-m-d');
        $this->dateTo            = now()->format('Y-m-d');
        $this->search            = '';
        $this->resetPage();
    }

    // ── Disposition modal ────────────────────────────────────────────────────────

    /** The owner decides every record; a shop manager decides goods returned at their shop. */
    public function canDecide(DamagedGood $record): bool
    {
        $u = auth()->user();

        return $u && app(\App\Services\Inventory\DamageDecisions::class)->canDecide($u, $record);
    }

    public function openDispositionModal(int $damagedGoodId): void
    {
        $record = DamagedGood::with('product')->findOrFail($damagedGoodId);
        abort_unless($this->canDecide($record), 403);
        $this->selectedDamagedGood = $record;
        $this->goodPieces = $record->isGoodReturn() ? (string) $record->quantity_damaged : '';
        $this->dispositionDecision = '';
        $this->dispositionNotes    = '';
        $this->clearancePrice = '';
        $this->clearanceQty   = (string) $this->selectedDamagedGood->quantity_damaged;
        $this->showDispositionModal = true;
    }

    public function closeDispositionModal(): void
    {
        $this->showDispositionModal = false;
        $this->selectedDamagedGood = null;
        $this->dispositionDecision = '';
        $this->dispositionNotes    = '';
        $this->clearancePrice = '';
        $this->clearanceQty   = '';
        $this->goodPieces     = '';
    }

    public function saveDisposition(): void
    {
        $this->validate([
            'dispositionDecision' => 'required|in:return_to_supplier,dispose,discount_sale,write_off,repair,recover',
            'dispositionNotes'    => 'nullable|string|max:1000',
        ]);
        if (!$this->selectedDamagedGood) {
            session()->flash('error', 'No damaged good selected.');
            return;
        }
        // Fresh from the database: the decision is checked against the stored record
        $this->selectedDamagedGood = DamagedGood::with('product')->findOrFail($this->selectedDamagedGood->id);
        try {
            app(\App\Services\Inventory\DamageDecisions::class)->assertCanDecide(auth()->user(), $this->selectedDamagedGood, $this->dispositionDecision);
        } catch (\DomainException $e) {
            abort(403, $e->getMessage());
        }
        if (! $this->selectedDamagedGood->isPending()) {
            $this->dispatch('notification', ['type' => 'error', 'message' => 'This record has already been decided.']);
            $this->closeDispositionModal();
            return;
        }

        try {
            $user = auth()->user();

            if ($this->dispositionDecision === 'recover') {
                // Some pieces are fine: they go back into stock as an opened box
                $this->validate(['goodPieces' => 'required|numeric|min:1'], ['goodPieces.required' => 'Enter how many pieces are fine.', 'goodPieces.min' => 'Enter how many pieces are fine.']);
                try {
                    $dg = app(\App\Services\Inventory\DamagedRecoveryService::class)
                        ->recover($this->selectedDamagedGood, (int) $this->goodPieces, $user, $this->dispositionNotes ?: null);
                } catch (\DomainException $e) {
                    $this->addError('goodPieces', $e->getMessage());
                    return;
                }
                $left = (int) $dg->quantity_damaged;
                $this->dispatch('notification', ['type' => 'success', 'message' => $left > 0
                    ? "{$this->goodPieces} pieces are back in stock. {$left} still damaged: decide what to do with them."
                    : 'Every piece is back in stock.']);
                $this->closeDispositionModal();
                return;
            }

            if ($this->dispositionDecision === 'discount_sale') {
                // Clearance: the owner sets price per piece + how many go on sale
                $this->validate(['clearancePrice' => 'required|numeric|min:1', 'clearanceQty' => 'required|numeric|min:1'],
                    ['clearancePrice.required' => 'Enter the price per piece.', 'clearanceQty.required' => 'Enter how many pieces.']);
                try {
                    $dg = app(\App\Services\Sales\ClearanceService::class)
                        ->offer($this->selectedDamagedGood, (int) $this->clearancePrice, (int) $this->clearanceQty, $user);
                    if ($this->dispositionNotes !== '') {
                        $dg->update(['disposition_notes' => $this->dispositionNotes]);
                    }
                } catch (\DomainException $e) {
                    $this->addError('clearancePrice', $e->getMessage());
                    return;
                }
                $this->dispatch('notification', ['type' => 'success', 'message' => 'On clearance. The shop can now sell these pieces at that price.']);
                $this->closeDispositionModal();
                return;
            }

            $this->selectedDamagedGood->update([
                'disposition'              => DispositionType::from($this->dispositionDecision),
                'disposition_decided_by'   => $user->id,
                'disposition_decided_at'   => now(),
                'disposition_notes'        => $this->dispositionNotes,
            ]);

            app(\App\Services\Inventory\DamageDecisions::class)->notifyOwners($this->selectedDamagedGood, $user,
                $this->dispositionDecision === 'write_off' ? 'dismissed (written off)' : DispositionType::from($this->dispositionDecision)->label());

            ActivityLog::create([
                'user_id'           => $user->id,
                'user_name'         => $user->name,
                'action'            => 'disposition_decided',
                'entity_type'       => 'DamagedGood',
                'entity_id'         => $this->selectedDamagedGood->id,
                'entity_identifier' => $this->selectedDamagedGood->damage_reference,
                'old_values'        => ['disposition' => DispositionType::PENDING->value],
                'new_values'        => ['disposition' => $this->dispositionDecision, 'notes' => $this->dispositionNotes],
                'ip_address'        => request()->ip(),
                'user_agent'        => request()->header('User-Agent'),
            ]);

            $this->dispatch('notification', ['type' => 'success', 'message' => $this->dispositionDecision === 'write_off' ? 'Dismissed: written off.' : 'Decision saved.']);
            $this->closeDispositionModal();
        } catch (\Exception $e) {
            session()->flash('error', 'Failed: ' . $e->getMessage());
        }
    }

    // ── Manual record form ───────────────────────────────────────────────────────

    public function openRecordForm(): void
    {
        $this->showRecordForm = true;
        $this->resetRecordForm();
    }

    public function closeRecordForm(): void
    {
        $this->showRecordForm = false;
        $this->resetRecordForm();
    }

    protected function resetRecordForm(): void
    {
        $this->recordProductSearch  = '';
        $this->recordProductId      = null;
        $this->recordProductName    = '';
        $this->recordProductResults = [];
        $this->showProductDropdown  = false;
        $this->recordQuantity       = '';
        $this->recordEstimatedLoss  = '';
        $this->recordDescription    = '';
        $this->recordLocationId     = '';
    }

    public function searchRecordProduct(): void
    {
        if (strlen($this->recordProductSearch) < 2) {
            $this->recordProductResults = [];
            $this->showProductDropdown  = false;
            return;
        }

        $this->recordProductResults = Product::where('name', 'ilike', '%' . $this->recordProductSearch . '%')
            ->orWhere('sku', 'ilike', '%' . $this->recordProductSearch . '%')
            ->limit(8)
            ->get(['id', 'name', 'sku'])
            ->map(fn($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku ?? ''])
            ->toArray();

        $this->showProductDropdown = count($this->recordProductResults) > 0;
    }

    public function selectRecordProduct(int $id, string $name): void
    {
        $this->recordProductId     = $id;
        $this->recordProductName   = $name;
        $this->recordProductSearch = $name;
        $this->showProductDropdown = false;
        $this->recordProductResults = [];
    }

    public function saveRecord(): void
    {
        $rules = [
            'recordProductId'     => 'required|integer|exists:products,id',
            'recordQuantity'      => 'required|integer|min:1',
            'recordEstimatedLoss' => 'required|integer|min:0',
            'recordDescription'   => 'nullable|string|max:1000',
        ];

        if ($this->isOwner) {
            $rules['recordLocationId'] = 'required|integer';
        }

        $this->validate($rules);

        try {
            $user = auth()->user();

            // Resolve location for owner
            $locType = $this->locationType ? LocationType::from($this->locationType) : null;
            $locId   = $this->locationId;

            if ($this->isOwner && $this->recordLocationId) {
                // Owner picks a specific shop
                $locType = LocationType::SHOP;
                $locId   = (int) $this->recordLocationId;
            }

            // Recorded per product: joins this place's waiting record for the product, if any
            $record = app(\App\Services\Inventory\DamagedGoodsLedger::class)->add(
                Product::findOrFail($this->recordProductId), $locType, (int) $locId,
                (int) $this->recordQuantity, (int) $this->recordEstimatedLoss, $user, [
                    'source_type' => 'manual',
                    'condition'   => 'damaged',
                    'description' => trim($this->recordDescription) !== '' ? $this->recordDescription : null,
                ]
            );
            $ref = $record->damage_reference;

            ActivityLog::create([
                'user_id'           => $user->id,
                'user_name'         => $user->name,
                'action'            => 'damaged_good_recorded',
                'entity_type'       => 'DamagedGood',
                'entity_id'         => $record->id,
                'entity_identifier' => $ref,
                'new_values'        => [
                    'product_id'       => $this->recordProductId,
                    'quantity_damaged' => $this->recordQuantity,
                    'estimated_loss'   => $this->recordEstimatedLoss,
                    'source'           => 'manual',
                ],
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->header('User-Agent'),
            ]);

            session()->flash('success', "Damage record {$ref} created.");
            $this->closeRecordForm();
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to record: ' . $e->getMessage());
        }
    }

    // ── KPI stats ────────────────────────────────────────────────────────────────

    protected function getKpiStats(): array
    {
        $q = DamagedGood::query()->where('source_type', '!=', 'return');

        if ($this->isOwner) {
            if ($this->locationFilter !== 'all') {
                $q->where('location_id', (int) $this->locationFilter);
            }
        } else {
            $q->where('location_type', $this->locationType)
              ->where('location_id', $this->locationId);
        }

        if ($this->dateFrom) {
            $q->whereDate('recorded_at', '>=', $this->dateFrom);
        }
        if ($this->dateTo) {
            $q->whereDate('recorded_at', '<=', $this->dateTo);
        }

        // Every card and footer figure in one pass
        $c = $q->toBase()->selectRaw("
                COUNT(*)                                                                        AS total_damaged,
                COUNT(*) FILTER (WHERE disposition = 'pending')                                 AS pending_count,
                COALESCE(SUM(quantity_damaged), 0)                                              AS total_quantity,
                COALESCE(SUM(estimated_loss), 0)                                                AS total_loss,
                COALESCE(SUM(quantity_damaged) FILTER (WHERE disposition = 'pending'), 0)       AS pending_quantity,
                COALESCE(SUM(estimated_loss) FILTER (WHERE disposition = 'pending'), 0)         AS pending_loss,
                COALESCE(SUM(quantity_damaged) FILTER (WHERE location_type = 'shop'), 0)        AS shop_quantity,
                COALESCE(SUM(quantity_damaged) FILTER (WHERE location_type = 'warehouse'), 0)   AS warehouse_quantity,
                COALESCE(SUM(estimated_loss) FILTER (WHERE disposition = 'write_off'), 0)       AS written_off_loss,
                COALESCE(SUM(estimated_loss) FILTER (WHERE disposition = 'return_to_supplier'), 0) AS supplier_loss,
                MIN(recorded_at) FILTER (WHERE disposition = 'pending')                         AS oldest_pending_at
            ")->first();

        $stats = collect((array) $c)->except('oldest_pending_at')->map(fn ($v) => (int) $v)->all();
        $stats['decided_count']  = $stats['total_damaged'] - $stats['pending_count'];
        $stats['other_loss']     = $stats['total_loss'] - $stats['written_off_loss'] - $stats['supplier_loss'];
        $stats['avg_quantity']   = $stats['total_damaged'] > 0 ? round($stats['total_quantity'] / $stats['total_damaged'], 1) : 0;
        $stats['oldest_pending'] = $c->oldest_pending_at ? local_time($c->oldest_pending_at)->diffForHumans(short: true) : null;

        return $stats;
    }

    // ── Render ───────────────────────────────────────────────────────────────────

    public function render()
    {
        // Returned items have their own page (Returned Items): this page is damage only
        $query = DamagedGood::query()
            ->where('source_type', '!=', 'return')
            ->with(['product', 'recordedBy', 'dispositionDecidedBy'])
            ->latest('recorded_at');

        if ($this->isOwner) {
            if ($this->locationFilter !== 'all') {
                $query->where('location_id', (int) $this->locationFilter);
            }
        } else {
            $query->where('location_type', $this->locationType)
                  ->where('location_id', $this->locationId);
        }

        if ($this->dispositionFilter !== 'all') {
            $query->byDisposition(DispositionType::from($this->dispositionFilter));
        }

        if ($this->dateFrom) {
            $query->whereDate('recorded_at', '>=', $this->dateFrom);
        }
        if ($this->dateTo) {
            $query->whereDate('recorded_at', '<=', $this->dateTo);
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('damage_reference', 'ilike', '%' . $this->search . '%')
                  ->orWhere('damage_description', 'ilike', '%' . $this->search . '%')
                  ->orWhereHas('product', fn($pq) => $pq->where('name', 'ilike', '%' . $this->search . '%'));
            });
        }

        $damagedGoods = $query->paginate(20);

        $locations = $this->isOwner
            ? collect()
                ->merge(Shop::orderBy('name')->get()->map(fn($s) => ['id' => $s->id, 'name' => $s->name, 'type' => 'Shop']))
                ->merge(Warehouse::orderBy('name')->get()->map(fn($w) => ['id' => $w->id, 'name' => $w->name, 'type' => 'Warehouse']))
            : collect();

        // Shops for owner record form
        $shops = $this->isOwner
            ? Shop::where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('livewire.shop.damaged-goods.damaged-goods-list', [
            'damagedGoods'    => $damagedGoods,
            'kpiStats'        => $this->getKpiStats(),
            'locations'       => $locations,
            'shops'           => $shops,
            'dispositionTypes' => DispositionType::cases(),
            'returnedWaiting' => DamagedGood::pendingDisposition()->where('source_type', 'return')->where('quantity_damaged', '>', 0)
                ->when(! $this->isOwner, fn ($q) => $q->where('location_type', $this->locationType)->where('location_id', $this->locationId))
                ->count(),
        ]);
    }
}
