<?php

namespace App\Livewire\Owner\Inventory;

use App\Enums\BoxStatus;
use App\Models\Box;
use App\Models\Shop;
use App\Services\Sales\ShortBoxService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Owner: opened boxes that are missing pieces. Set the price a shop sells one for
 * (as a single final sale), change it, or take the offer back.
 */
class ShortBoxes extends Component
{
    use WithPagination;

    #[Url(as: 'shop')]
    public string $shopFilter = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $show = 'all';          // all | offered | unpriced

    public ?int $pricingId = null;
    public $price = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->isOwner() || $user->isAdmin()), 403);
    }

    public function updatingSearch(): void     { $this->resetPage(); }
    public function updatingShopFilter(): void { $this->resetPage(); }
    public function updatingShow(): void       { $this->resetPage(); }

    private function base()
    {
        return Box::query()
            ->where('location_type', 'shop')
            ->where('status', BoxStatus::PARTIAL)
            ->where('items_remaining', '>', 0)
            ->whereColumn('items_remaining', '<', 'items_total')
            ->when($this->shopFilter !== 'all', fn ($q) => $q->where('location_id', (int) $this->shopFilter));
    }

    private function applyOffer($q, bool $offered)
    {
        return $offered
            ? $q->whereNotNull('short_sale_price')->whereColumn('short_offer_pieces', 'items_remaining')
            : $q->where(fn ($w) => $w->whereNull('short_sale_price')->orWhereColumn('short_offer_pieces', '!=', 'items_remaining'));
    }

    public function getStatsProperty(): array
    {
        $offer = 'short_sale_price IS NOT NULL AND short_offer_pieces = items_remaining';

        $r = $this->base()->toBase()
            ->join('products', 'products.id', '=', 'boxes.product_id')
            ->selectRaw("
                COUNT(*)                                                                        AS total,
                COUNT(DISTINCT boxes.location_id)                                               AS shops,
                COALESCE(SUM(items_remaining), 0)                                               AS pieces,
                COALESCE(SUM(items_total - items_remaining), 0)                                 AS missing,
                COUNT(*) FILTER (WHERE {$offer})                                                AS offered,
                COALESCE(SUM(short_sale_price) FILTER (WHERE {$offer}), 0)                      AS offered_value,
                COALESCE(SUM(items_remaining) FILTER (WHERE {$offer}), 0)                       AS offered_pieces,
                COUNT(*) FILTER (WHERE {$offer} AND short_sale_price < products.purchase_price * items_remaining) AS below_cost,
                COUNT(*) FILTER (WHERE NOT ({$offer}) OR short_sale_price IS NULL)              AS unpriced,
                COUNT(*) FILTER (WHERE (NOT ({$offer}) OR short_sale_price IS NULL) AND short_ref_type = 'return') AS from_exchange,
                MIN(boxes.updated_at) FILTER (WHERE NOT ({$offer}) OR short_sale_price IS NULL) AS oldest
            ")->first();

        $s = collect((array) $r)->except('oldest')->map(fn ($v) => (int) $v)->all();
        $s['oldest'] = $r->oldest ? local_time($r->oldest)->diffForHumans(short: true) : null;

        return $s;
    }

    public function openPrice(int $boxId): void
    {
        $box = Box::find($boxId);
        $service = app(ShortBoxService::class);
        if (! $box || ! $service->isShort($box)) {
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
            $this->toast('success', 'Short box on offer. Shop managers can now sell it at that price.');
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
        $service = app(ShortBoxService::class);

        $query = $this->base()->with('product');
        if ($this->show === 'offered') {
            $this->applyOffer($query, true);
        } elseif ($this->show === 'unpriced') {
            $this->applyOffer($query, false);
        }
        if (trim($this->search) !== '') {
            $term = '%' . addcslashes(trim($this->search), '\\%_') . '%';
            $query->where(fn ($w) => $w
                ->whereHas('product', fn ($p) => $p->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term))
                ->orWhere('box_code', 'ilike', $term));
        }

        return view('livewire.owner.inventory.short-boxes', [
            'boxes'      => $query->orderByDesc('updated_at')->paginate(20),
            'shops'      => Shop::orderBy('name')->pluck('name', 'id'),
            'stats'      => $this->stats,
            'service'    => $service,
            'pricingBox' => $this->pricingId ? Box::with('product')->find($this->pricingId) : null,
        ]);
    }
}
