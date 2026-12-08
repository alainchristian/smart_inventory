<?php

namespace App\Livewire\Inventory;

use App\Enums\BoxStatus;
use App\Models\Box;
use App\Models\Shop;
use App\Services\Sales\LooseBoxService;
use App\Services\Sales\ShortBoxService;
use App\Services\SettingsService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Opened boxes at shops (exchange, damage, a return…).
 * - Products sold by full box only: their pieces can be sold one by one at a piece
 *   price (automatic, or set here by the owner or that shop's manager).
 * - Any opened box missing pieces: the owner can offer it whole at one price (short box).
 * Owners see every shop; a shop manager sees their own shop only.
 */
class LooseBoxes extends Component
{
    use WithPagination;

    #[Url(as: 'shop')]
    public string $shopFilter = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $show = 'all';          // all | pieces | offered

    // Piece price sheet
    public ?int $pieceId = null;
    public $piecePrice = '';

    // Whole-box offer sheet (owner)
    public ?int $pricingId = null;
    public $price = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->isOwner() || $user->isAdmin() || $user->isShopManager()), 403);
    }

    public function updatingSearch(): void     { $this->resetPage(); }
    public function updatingShopFilter(): void { $this->resetPage(); }
    public function updatingShow(): void       { $this->resetPage(); }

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

    /** Owner filter "w5" = warehouse 5. */
    private function warehouseScope(): ?int
    {
        return $this->isOwner && preg_match('/^w(\d+)$/', $this->shopFilter, $m) ? (int) $m[1] : null;
    }

    /** Category ids that may NOT be sold loose (box-only), for SQL; null = every category is box-only. */
    private function boxOnlyFilter($q)
    {
        $settings = app(SettingsService::class);
        $loose = \App\Models\Category::pluck('id')
            ->filter(fn ($id) => $settings->categoryAllowsIndividualSales((int) $id))->values()->all();

        return $q->whereHas('product', fn ($p) => $p->where(fn ($c) => $c->whereNull('category_id')->orWhereNotIn('category_id', $loose ?: [0])));
    }

    /**
     * Opened boxes at shops; for the owner also loose boxes at warehouses (opened for an
     * exchange, damage…), which shops sell from their POS.
     */
    private function base()
    {
        $q = Box::query()->where('status', BoxStatus::PARTIAL)->where('items_remaining', '>', 0);

        if ($wh = $this->warehouseScope()) {
            return $this->boxOnlyFilter($q->where('location_type', 'warehouse')->where('location_id', $wh));
        }
        if ($shop = $this->shopScope()) {
            return $q->where('location_type', 'shop')->where('location_id', $shop);
        }

        return $q->where(fn ($w) => $w->where('location_type', 'shop')
            ->orWhere(fn ($x) => $this->boxOnlyFilter($x->where('location_type', 'warehouse'))));
    }

    public function getStatsProperty(): array
    {
        $offer = 'short_sale_price IS NOT NULL AND short_offer_pieces = items_remaining';

        $all = $this->base()->toBase()
            ->selectRaw("
                COUNT(*)                                                    AS total,
                COUNT(DISTINCT location_id)                                 AS shops,
                COALESCE(SUM(items_remaining), 0)                           AS pieces,
                COALESCE(SUM(items_total - items_remaining), 0)             AS missing,
                COUNT(*) FILTER (WHERE {$offer})                            AS offered,
                COALESCE(SUM(short_sale_price) FILTER (WHERE {$offer}), 0)  AS offered_value,
                COUNT(*) FILTER (WHERE short_ref_type = 'return')           AS from_exchange
            ")->first();

        $loose = $this->boxOnlyFilter($this->base())->toBase()
            ->join('products', 'products.id', '=', 'boxes.product_id')
            ->selectRaw('
                COUNT(*)                                                    AS loose,
                COALESCE(SUM(items_remaining), 0)                           AS loose_pieces,
                COUNT(*) FILTER (WHERE loose_piece_price IS NOT NULL)       AS custom,
                COUNT(*) FILTER (WHERE loose_piece_price IS NOT NULL AND loose_piece_price < products.purchase_price) AS below_cost
            ')->first();

        return collect((array) $all)->merge((array) $loose)->map(fn ($v) => (int) $v)->all();
    }

    // ── Piece price ───────────────────────────────────────────────────────

    public function openPiece(int $boxId): void
    {
        $box = Box::with('product')->find($boxId);
        $service = app(LooseBoxService::class);
        if (! $box || ! $service->isLooseBox($box) || ! $service->canPrice(auth()->user(), $box)) {
            $this->toast('error', 'That box can no longer be priced by the piece.');
            return;
        }
        $this->pieceId    = $boxId;
        $this->piecePrice = (string) $service->piecePrice($box);
        $this->resetErrorBag();
    }

    public function closePiece(): void
    {
        $this->pieceId = null;
        $this->piecePrice = '';
        $this->resetErrorBag();
    }

    public function savePiece(): void
    {
        $this->validate(['piecePrice' => 'required|numeric|min:1'], [
            'piecePrice.required' => 'Enter the price of one piece.', 'piecePrice.min' => 'Enter the price of one piece.',
        ]);
        $this->applyPiece((int) $this->piecePrice);
    }

    public function resetPiece(): void
    {
        $this->applyPiece(null);
    }

    private function applyPiece(?int $price): void
    {
        $box = Box::find($this->pieceId);
        if (! $box) {
            $this->closePiece();
            return;
        }
        try {
            app(LooseBoxService::class)->setPiecePrice($box, $price, auth()->user());
            $this->toast('success', $price === null
                ? 'Back to the automatic piece price.'
                : ($this->isOwner ? 'Piece price saved.' : 'Piece price saved. The owner has been notified.'));
            $this->closePiece();
        } catch (\DomainException $e) {
            $this->addError('piecePrice', $e->getMessage());
        }
    }

    // ── Whole-box offer (owner) ───────────────────────────────────────────

    public function openPrice(int $boxId): void
    {
        $box = Box::find($boxId);
        $service = app(ShortBoxService::class);
        if (! $this->isOwner || ! $box || ! $service->isShort($box)) {
            $this->toast('error', 'That box is no longer a short box.');
            return;
        }
        $this->pricingId = $boxId;
        $this->price = (string) ($service->isOffered($box) ? $box->short_sale_price : $service->suggestedPrice($box));
        $this->resetErrorBag();
    }

    public function closePrice(): void
    {
        $this->pricingId = null;
        $this->price = '';
        $this->resetErrorBag();
    }

    public function savePrice(): void
    {
        $this->validate(['price' => 'required|numeric|min:1'], ['price.required' => 'Enter the price for this box.', 'price.min' => 'Enter the price for this box.']);

        $box = Box::find($this->pricingId);
        if (! $box) {
            $this->closePrice();
            return;
        }

        try {
            app(ShortBoxService::class)->offer($box, (int) $this->price, auth()->user());
            $this->toast('success', 'Box on offer. The shop can now sell it whole at that price.');
            $this->closePrice();
        } catch (\DomainException $e) {
            $this->addError('price', $e->getMessage());
        }
    }

    public function withdraw(int $boxId): void
    {
        $box = Box::find($boxId);
        if (! $box) {
            return;
        }
        try {
            app(ShortBoxService::class)->withdraw($box, auth()->user());
            $this->toast('success', 'Offer withdrawn.');
        } catch (\DomainException $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    private function toast(string $type, string $message): void
    {
        $this->dispatch('notification', ['type' => $type, 'message' => $message]);
    }

    public function render()
    {
        $query = $this->base()->with(['product', 'loosePriceBy:id,name']);
        if ($this->show === 'pieces') {
            $this->boxOnlyFilter($query);
        } elseif ($this->show === 'offered') {
            $query->whereNotNull('short_sale_price')->whereColumn('short_offer_pieces', 'items_remaining');
        }
        if (trim($this->search) !== '') {
            $term = '%' . addcslashes(trim($this->search), '\\%_') . '%';
            $query->where(fn ($w) => $w
                ->whereHas('product', fn ($p) => $p->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term))
                ->orWhere('box_code', 'ilike', $term));
        }

        return view('livewire.inventory.loose-boxes', [
            'boxes'      => $query->orderByDesc('updated_at')->paginate(20),
            'shops'      => Shop::orderBy('name')->pluck('name', 'id'),
            'warehouses' => $this->isOwner ? \App\Models\Warehouse::orderBy('name')->pluck('name', 'id') : collect(),
            'stats'      => $this->stats,
            'loose'      => app(LooseBoxService::class),
            'short'      => app(ShortBoxService::class),
            'pieceBox'   => $this->pieceId ? Box::with('product')->find($this->pieceId) : null,
            'pricingBox' => $this->pricingId ? Box::with('product')->find($this->pricingId) : null,
        ]);
    }
}
