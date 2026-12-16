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
    public string $causeFilter       = 'all';

    // Follow-up sheet (back from repair / settle a supplier claim)
    public ?int   $followId     = null;
    public string $claimResult  = 'credited';   // credited | replaced | rejected
    public $followAmount = '';
    public $followPieces = '';
    public string $followNote   = '';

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
    public string $recordDescription    = '';
    public string $recordLocationId     = ''; // for owner: selected location
    public string $recordCause          = 'broken';

    protected $queryString = [
        'dispositionFilter' => ['except' => 'all'],
        'causeFilter'       => ['except' => 'all'],
        'locationFilter'    => ['except' => 'all'],
        'dateFrom'          => ['except' => ''],
        'dateTo'            => ['except' => ''],
        'search'            => ['except' => ''],
    ];

    public function mount(): void
    {
        $shopId = auth()->user()->location_id;
        $user = auth()->user();

        // The open-register gate is a shop thing: warehouse staff record damage without one
        if (! $user->isWarehouseManager() && ! $this->checkSession($shopId)) {
            return;
        }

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

    public function setCauseFilter(string $value): void
    {
        $this->causeFilter = array_key_exists($value, DamagedGood::CAUSES) ? $value : 'all';
        $this->resetPage();
    }

    public function updatingSearch(): void       { $this->resetPage(); }
    public function updatingLocationFilter(): void { $this->resetPage(); }
    public function updatingDateFrom(): void     { $this->resetPage(); }
    public function updatingDateTo(): void       { $this->resetPage(); }

    public function resetFilters(): void
    {
        $this->dispositionFilter = 'all';
        $this->causeFilter       = 'all';
        $this->locationFilter    = 'all';
        $this->dateFrom          = now()->subDays(30)->format('Y-m-d');
        $this->dateTo            = now()->format('Y-m-d');
        $this->search            = '';
        $this->resetPage();
    }

    // ── Disposition modal ────────────────────────────────────────────────────────

    /** The owner decides every record; a shop manager decides what is held at their shop. */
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

            app(\App\Services\Inventory\DamagedDecisionService::class)->decide($this->selectedDamagedGood,
                [$this->dispositionDecision => (int) $this->selectedDamagedGood->quantity_damaged], $user,
                note: $this->dispositionNotes ?: null);
            $this->dispatch('notification', ['type' => 'success', 'message' => match ($this->dispositionDecision) {
                'write_off'          => 'Written off.',
                'return_to_supplier' => 'Back to the supplier. Settle the claim under Follow up.',
                'repair'             => 'Sent for repair. Record it back under Follow up.',
                default              => 'Decision saved.',
            }]);
            $this->closeDispositionModal();
        } catch (\Exception $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => 'Not saved: ' . $e->getMessage()]);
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
        $this->recordDescription    = '';
        $this->recordLocationId     = '';
        $this->recordCause          = 'broken';
    }

    /** Where this damage is being recorded: [type, id] (owner picks one; managers use their own). */
    protected function recordPlace(): ?array
    {
        if (! $this->isOwner) {
            return $this->locationType && $this->locationId ? [LocationType::from($this->locationType), (int) $this->locationId] : null;
        }
        if (preg_match('/^(shop|warehouse):(\d+)$/', $this->recordLocationId, $m)) {
            return [LocationType::from($m[1]), (int) $m[2]];
        }

        return null;
    }

    /** Products that are in stock at that place (sealed or opened boxes), with how many pieces. */
    protected function productsInStock(string $term = '', int $limit = 40, ?int $only = null)
    {
        $place = $this->recordPlace();
        if (! $place) {
            return collect();
        }
        $stock = \App\Models\Box::query()
            ->where('location_type', $place[0])->where('location_id', $place[1])
            ->whereIn('status', ['full', 'partial'])->where('items_remaining', '>', 0)
            ->when($only, fn ($q) => $q->where('product_id', $only))
            ->groupBy('product_id')->selectRaw('product_id, SUM(items_remaining) AS pieces')
            ->pluck('pieces', 'product_id');

        return Product::query()->whereIn('id', $stock->keys())->where('is_active', true)
            ->when(trim($term) !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', '%' . trim($term) . '%')->orWhere('sku', 'ilike', '%' . trim($term) . '%')))
            ->orderBy('name')->limit($limit)->get(['id', 'name', 'sku', 'selling_price'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku ?? '', 'pieces' => (int) $stock[$p->id], 'price' => (int) $p->selling_price]);
    }

    /** Opens the list as soon as the field is clicked: everything in stock here, narrowed as you type. */
    public function searchRecordProduct(): void
    {
        $term = $this->recordProductId && $this->recordProductSearch === $this->recordProductName ? '' : $this->recordProductSearch;
        $this->recordProductResults = $this->productsInStock($term, trim($term) === '' ? 40 : 15)->all();
        $this->showProductDropdown  = true;
    }

    public function closeProductList(): void
    {
        $this->showProductDropdown = false;
    }

    public function updatedRecordProductSearch(): void
    {
        if ($this->recordProductId && $this->recordProductSearch !== $this->recordProductName) {
            $this->recordProductId   = null;
            $this->recordProductName = '';
        }
        $this->searchRecordProduct();
    }

    /** A different place has different stock: start the product over. */
    public function updatedRecordLocationId(): void
    {
        $this->recordProductId = null;
        $this->recordProductName = $this->recordProductSearch = '';
        $this->recordProductResults = [];
        $this->showProductDropdown = false;
    }

    public function selectRecordProduct(int $id, string $name): void
    {
        $this->recordProductId     = $id;
        $this->recordProductName   = $name;
        $this->recordProductSearch = $name;
        $this->showProductDropdown = false;
        $this->recordProductResults = [];
    }

    /** The loss at the selling price of the pieces: worked out, never typed. */
    public function getRecordEstimateProperty(): int
    {
        if (! $this->recordProductId || (int) $this->recordQuantity < 1) {
            return 0;
        }

        return (int) round((int) (Product::whereKey($this->recordProductId)->value('selling_price') ?? 0) * (int) $this->recordQuantity);
    }

    public function saveRecord(): void
    {
        $rules = [
            'recordProductId'     => 'required|integer|exists:products,id',
            'recordQuantity'      => 'required|integer|min:1',
            'recordDescription'   => 'nullable|string|max:1000',
            'recordCause'         => 'required|in:broken,expired,theft,other',
        ];

        if ($this->isOwner) {
            $rules['recordLocationId'] = ['required', 'regex:/^(shop|warehouse):\d+$/'];
        }

        $this->validate($rules, ['recordLocationId.required' => 'Choose where it happened.', 'recordLocationId.regex' => 'Choose where it happened.']);

        $here = $this->productsInStock(only: (int) $this->recordProductId)->first();
        if (! $here) {
            $this->addError('recordProductId', 'This product is not in stock here. Pick one from the list.');

            return;
        }
        if ((int) $this->recordQuantity > $here['pieces']) {
            $this->addError('recordQuantity', "Only {$here['pieces']} are in stock here.");

            return;
        }

        try {
            $user = auth()->user();

            [$locType, $locId] = $this->recordPlace();

            // Recorded per product (joins this place's waiting record, if any), and the
            // pieces leave stock at once: damaged goods can't be sold
            $record = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $locType, $locId) {
                $record = app(\App\Services\Inventory\DamagedGoodsLedger::class)->add(
                    Product::findOrFail($this->recordProductId), $locType, (int) $locId,
                    (int) $this->recordQuantity, $this->recordEstimate, $user, [
                        'source_type' => 'manual',
                        'cause'       => $this->recordCause,
                        'condition'   => 'damaged',
                        'description' => trim($this->recordDescription) !== '' ? $this->recordDescription : null,
                    ]
                );
                $taken = app(\App\Services\Inventory\DamagedStock::class)->takeOut($record, (int) $this->recordQuantity, $user);
                if ($taken < (int) $this->recordQuantity) {
                    throw new \DomainException('The stock here just changed. Check the quantity and try again.');
                }

                return $record;
            });
            $ref = $record->damage_reference;
            $this->tellOwners($record, $user, (int) $this->recordQuantity);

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
                    'estimated_loss'   => $this->recordEstimate,
                    'source'           => 'manual',
                    ($locType === LocationType::SHOP ? 'shop_id' : 'warehouse_id') => $locId,
                    'cause'            => $this->recordCause,
                ],
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->header('User-Agent'),
            ]);

            $this->dispatch('notification', ['type' => 'success', 'message' => "Damage recorded ({$ref}). The pieces are out of stock."]);
            $this->closeRecordForm();
        } catch (\Exception $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => 'Not recorded: ' . $e->getMessage()]);
        }
    }

    /** The owner decides what happens next, so they are told when someone else records damage. */
    protected function tellOwners(DamagedGood $record, \App\Models\User $by, int $pieces): void
    {
        if ($by->isOwner() || $by->isAdmin()) {
            return;
        }
        $record->loadMissing('product');
        foreach (\App\Models\User::where('role', 'owner')->where('is_active', true)->get() as $owner) {
            \App\Models\Alert::create([
                'title'        => 'Damage Recorded',
                'message'      => "{$by->name} ({$this->locationName}) recorded {$pieces} × " . ($record->product?->name ?? 'a product')
                    . " as {$record->causeLabel()} ({$record->damage_reference}). They are waiting for a decision.",
                'severity'     => \App\Enums\AlertSeverity::WARNING,
                'entity_type'  => 'damaged_good',
                'entity_id'    => $record->id,
                'user_id'      => $owner->id,
                'action_url'   => route('owner.damaged-goods.index'),
                'action_label' => 'Decide',
            ]);
        }
    }

    // ── Follow up: back from repair, supplier claims ────────────────────────────

    /** Records this person may see (same scope as the list, without filters). */
    protected function base()
    {
        $q = DamagedGood::query()->where('source_type', '!=', 'return');
        if (! $this->isOwner) {
            $q->where('location_type', $this->locationType)->where('location_id', $this->locationId);
        }

        return $q;
    }

    public function openFollow(int $id): void
    {
        $record = $this->base()->findOrFail($id);
        abort_unless($record->isAtRepair() || ($record->hasOpenClaim() && $this->isOwner), 403);
        $this->followId     = $record->id;
        $this->claimResult  = 'credited';
        $this->followAmount = '';
        $this->followPieces = '';
        $this->followNote   = '';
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
        $service = app(\App\Services\Inventory\DamagedDecisionService::class);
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

    // ── KPI stats ────────────────────────────────────────────────────────────────

    protected function getKpiStats(): array
    {
        $q = $this->base();

        if ($this->isOwner && $this->locationFilter !== 'all') {
            $q->where('location_id', (int) $this->locationFilter);
        }
        if ($this->dateFrom) {
            $q->whereDate('recorded_at', '>=', $this->dateFrom);
        }
        if ($this->dateTo) {
            $q->whereDate('recorded_at', '<=', $this->dateTo);
        }

        // Every card and footer figure in one pass. Cost uses purchase price (the owner only sees it).
        $c = $q->toBase()->selectRaw("
                COUNT(*)                                                                        AS total_damaged,
                COUNT(*) FILTER (WHERE disposition = 'pending')                                 AS pending_count,
                COALESCE(SUM(quantity_damaged), 0)                                              AS total_quantity,
                COALESCE(SUM(estimated_loss), 0)                                                AS total_loss,
                COALESCE(SUM(quantity_damaged) FILTER (WHERE disposition = 'pending'), 0)       AS pending_quantity,
                COALESCE(SUM(estimated_loss) FILTER (WHERE disposition = 'pending'), 0)         AS pending_loss,
                COALESCE(SUM(estimated_loss) FILTER (WHERE disposition = 'write_off'), 0)       AS written_off_loss,
                COALESCE(SUM(loss_recovered), 0)                                                AS recovered,
                COALESCE(SUM(quantity_damaged) FILTER (WHERE source_type = 'transfer'), 0)      AS transit_damage_qty,
                COALESCE(SUM(quantity_damaged) FILTER (WHERE source_type = 'transfer_lost'), 0) AS transit_lost_qty,
                COALESCE(SUM(quantity_damaged) FILTER (WHERE source_type NOT IN ('transfer', 'transfer_lost')), 0) AS store_qty,
                COALESCE(SUM(quantity_damaged * COALESCE((SELECT purchase_price FROM products WHERE products.id = damaged_goods.product_id), 0)), 0) AS cost_loss,
                MIN(recorded_at) FILTER (WHERE disposition = 'pending')                         AS oldest_pending_at
            ")->first();

        $stats = collect((array) $c)->except('oldest_pending_at')->map(fn ($v) => (int) $v)->all();
        $stats['decided_count']  = $stats['total_damaged'] - $stats['pending_count'];
        $stats['net_loss']       = max(0, $stats['total_loss'] - $stats['recovered']);
        $stats['oldest_pending'] = $c->oldest_pending_at ? local_time($c->oldest_pending_at)->diffForHumans(short: true) : null;
        $stats['follow_count']   = $this->base()
            ->where(fn ($f) => $f->where(fn ($r) => $r->where('disposition', DispositionType::REPAIR)->whereNull('repair_returned_at'))
                ->orWhere(fn ($r) => $r->where('disposition', DispositionType::RETURN_TO_SUPPLIER)->where('claim_status', 'open')))
            ->count();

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

        if ($this->dispositionFilter === 'follow') {
            $query->where(fn ($f) => $f->where(fn ($r) => $r->where('disposition', DispositionType::REPAIR)->whereNull('repair_returned_at'))
                ->orWhere(fn ($r) => $r->where('disposition', DispositionType::RETURN_TO_SUPPLIER)->where('claim_status', 'open')));
        } elseif ($this->dispositionFilter !== 'all') {
            $query->byDisposition(DispositionType::from($this->dispositionFilter));
        }

        if ($this->causeFilter !== 'all') {
            $query->where(function ($c) {
                match ($this->causeFilter) {
                    'transit_damage'  => $c->where('source_type', 'transfer'),
                    'lost_in_transit' => $c->where('source_type', 'transfer_lost'),
                    default           => $c->whereNotIn('source_type', ['transfer', 'transfer_lost'])
                        ->when($this->causeFilter === 'other',
                            fn ($o) => $o->where(fn ($n) => $n->whereNull('damage_cause')->orWhereNotIn('damage_cause', ['broken', 'expired', 'theft'])),
                            fn ($o) => $o->where('damage_cause', $this->causeFilter)),
                };
            });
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

        $damagedGoods = $query->with('box:id,box_code,expiry_date')->paginate(20);

        // Who was handling it: transfer records name the transporter and driver
        $transfers = \App\Models\Transfer::with('transporter:id,name')
            ->whereIn('id', $damagedGoods->getCollection()->whereIn('source_type', ['transfer', 'transfer_lost'])->pluck('source_id')->filter()->unique())
            ->get(['id', 'transfer_number', 'transporter_id', 'handed_to_name'])->keyBy('id');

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
            'transfers'       => $transfers,
            'following'       => $this->followId ? $this->base()->with('product')->find($this->followId) : null,
            'kpiStats'        => $this->getKpiStats(),
            'locations'       => $locations,
            'shops'           => $shops,
            'recordWarehouses' => $this->isOwner ? Warehouse::orderBy('name')->get(['id', 'name']) : collect(),
            'dispositionTypes' => DispositionType::cases(),
            'returnedWaiting' => DamagedGood::pendingDisposition()->where('source_type', 'return')->where('quantity_damaged', '>', 0)
                ->when(! $this->isOwner, fn ($q) => $q->where('location_type', $this->locationType)->where('location_id', $this->locationId))
                ->count(),
        ]);
    }
}
