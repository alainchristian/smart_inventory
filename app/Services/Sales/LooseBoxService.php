<?php

namespace App\Services\Sales;

use App\Enums\AlertSeverity;
use App\Enums\BoxStatus;
use App\Models\Alert;
use App\Models\Box;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use App\Support\RowLock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loose boxes: an opened box (exchange, damage, a return…) of a product whose
 * category is sold by full box only. The full-box rule is broken for that box only:
 * its pieces can be sold one by one. A sealed box is never opened for this.
 *
 * Piece price = the box's own price if the owner or the shop manager set one,
 * otherwise automatic: box price ÷ box size. A manager's change notifies the owner.
 */
class LooseBoxService
{
    public const MODE = 'loose_box';

    /** Box price ÷ box size, rounded. */
    public function autoPiecePrice(Product $product): int
    {
        return (int) round($product->calculateBoxPrice() / max(1, (int) $product->items_per_box));
    }

    public function piecePrice(Box $box): int
    {
        $box->loadMissing('product');

        return $box->loose_piece_price !== null ? (int) $box->loose_piece_price : $this->autoPiecePrice($box->product);
    }

    /** Pieces of this product are normally sold only inside a full box. */
    public function isBoxOnly(Product $product): bool
    {
        return ! app(SettingsService::class)->categoryAllowsIndividualSales($product->category_id);
    }

    /**
     * Its opened boxes sell from the Loose boxes strip: single pieces can't be
     * sold from the product's card (box-only category, or "Sell single pieces"
     * off), so the strip is how an opened box gets used up.
     */
    public function sellsFromItsBox(Product $product): bool
    {
        return $this->isBoxOnly($product) || $product->sell_single_pieces === false;
    }

    /** An opened box at a shop or a warehouse, with pieces left, of such a product. */
    public function isLooseBox(Box $box): bool
    {
        $box->loadMissing('product');

        return in_array($box->location_type?->value, ['shop', 'warehouse'], true)
            && $box->status === BoxStatus::PARTIAL
            && (int) $box->items_remaining > 0
            && $box->product !== null
            && $this->sellsFromItsBox($box->product);
    }

    /** Loose boxes a shop can sell from right now (oldest first). */
    public function forShop(int $shopId): Collection
    {
        $shop = Shop::find($shopId);

        return Box::with('product.category')
            ->where('location_type', 'shop')->where('location_id', $shopId)
            ->where('status', BoxStatus::PARTIAL)
            ->where('items_remaining', '>', 0)
            ->orderBy('received_at')->orderBy('id')
            ->get()
            ->filter(fn (Box $b) => $b->product?->is_active
                && $this->sellsFromItsBox($b->product)
                && (! $shop || $shop->sellsProduct($b->product)))
            ->values();
    }

    /**
     * Loose boxes at a warehouse (opened for an exchange, damage…), sold from the POS of a
     * shop it serves and handed over in the Fulfillment queue like any warehouse item.
     */
    public function forWarehouse(int $warehouseId, ?Shop $sellingShop = null): Collection
    {
        return Box::with('product.category')
            ->where('location_type', 'warehouse')->where('location_id', $warehouseId)
            ->where('status', BoxStatus::PARTIAL)
            ->where('items_remaining', '>', 0)
            ->orderBy('received_at')->orderBy('id')
            ->get()
            ->filter(fn (Box $b) => $b->product?->is_active
                && $this->sellsFromItsBox($b->product)
                && (! $sellingShop || $sellingShop->sellsProduct($b->product)))
            ->values();
    }

    /** May this person price this box? Owner / admin: any box. Shop manager: their own shop's. */
    public function canPrice(User $user, Box $box): bool
    {
        if ($user->isOwner() || $user->isAdmin()) {
            return true;
        }

        return $user->isShopManager()
            && $box->location_type?->value === 'shop'
            && (int) $user->location_id === (int) $box->location_id;
    }

    /**
     * Set the piece price of a loose box, or go back to the automatic price (null).
     *
     * @throws \DomainException
     */
    public function setPiecePrice(Box $box, ?int $price, User $by): Box
    {
        return DB::transaction(function () use ($box, $price, $by) {
            RowLock::fresh($box);
            $box->load('product');

            if (! $this->canPrice($by, $box)) {
                throw new \DomainException('You can only price loose boxes at your own shop.');
            }
            if (! $this->isLooseBox($box)) {
                throw new \DomainException('This box is not an opened box that is sold by the piece.');
            }
            if ($price !== null && $price < 1) {
                throw new \DomainException('Enter the price of one piece.');
            }

            $auto = $this->autoPiecePrice($box->product);
            if ($price === $auto) {
                $price = null;   // same as automatic: keep following the product's price
            }
            $old = $box->loose_piece_price;
            if ($old === $price || ($old !== null && $price !== null && (int) $old === $price)) {
                return $box;
            }

            $box->forceFill([
                'loose_piece_price' => $price,
                'loose_price_by'    => $price === null ? null : $by->id,
                'loose_price_at'    => $price === null ? null : now(),
            ])->save();

            $cost      = (int) $box->product->purchase_price;
            $newPrice  = $price ?? $auto;
            $belowCost = $newPrice < $cost;

            AuditLogger::log([
                'actor'             => $by,
                'action'            => 'loose_box_priced',
                'module'            => 'inventory',
                'entity_type'       => 'Box',
                'entity_id'         => $box->id,
                'entity_identifier' => $box->box_code,
                'old_values'        => ['loose_piece_price' => $old],
                'new_values'        => ['loose_piece_price' => $price],
                'details'           => [
                    'shop_id'    => (int) $box->location_id,
                    'product'    => $box->product->name,
                    'automatic'  => $auto,
                    'pieces'     => (int) $box->items_remaining,
                    'cost'       => $cost,
                    'below_cost' => $belowCost,
                ],
                'severity'          => $belowCost ? 'warning' : 'info',
            ]);

            // A shop manager's change is the owner's to know about
            if (! ($by->isOwner() || $by->isAdmin())) {
                $shopName = Shop::whereKey($box->location_id)->value('name');
                $what     = $price === null
                    ? 'back to the automatic ' . number_format($auto) . ' RWF'
                    : number_format($price) . ' RWF (automatic ' . number_format($auto) . ')';

                foreach (User::where('role', 'owner')->where('is_active', true)->get() as $owner) {
                    Alert::create([
                        'title'        => 'Loose Box Price Changed',
                        'message'      => "{$by->name} set the piece price of {$box->product->name} ({$box->box_code}) at {$shopName} to {$what}."
                            . ($belowCost ? ' That is below cost (' . number_format($cost) . ' RWF).' : ''),
                        'severity'     => $belowCost ? AlertSeverity::WARNING : AlertSeverity::INFO,
                        'entity_type'  => 'box',
                        'entity_id'    => $box->id,
                        'user_id'      => $owner->id,
                        'action_url'   => route('owner.loose-boxes'),
                        'action_label' => 'View loose boxes',
                    ]);
                }
            }

            return $box;
        });
    }

    /**
     * Sell a loose box inside a sale being built: some of its pieces, or the whole box
     * (every piece left, as one line). The list price comes from the box (piece price ×
     * pieces); the seller may change it at the till like any price (reason + owner
     * approval above the threshold, checked by the POS). Returns [line total, modified].
     *
     * @return array{0:int,1:bool}
     */
    public function sellInSale(Sale $sale, int $boxId, int $qty, int $locationId, ?int $price = null, bool $whole = false, ?string $reason = null,
        string $where = 'shop'): array
    {
        $box = Box::with('product')->whereKey($boxId)->lockForUpdate()->first();

        if (! $box || $box->location_type?->value !== $where || (int) $box->location_id !== $locationId || ! $this->isLooseBox($box)) {
            throw new \DomainException('That loose box can no longer be sold by the piece (it was sold, moved or is full again). Remove it from the cart.');
        }
        $left = (int) $box->items_remaining;
        if ($whole) {
            if ($qty !== $left) {
                throw new \DomainException("That loose box of {$box->product->name} now holds {$left} pieces. Open it again in the cart.");
            }
        } elseif ($qty < 1 || $qty > $left) {
            throw new \DomainException("Only {$left} pieces of {$box->product->name} left in that loose box.");
        }

        $piece = $this->piecePrice($box);
        $list  = $whole ? $piece * $qty : $piece;            // per piece, or the whole box
        $price = $price === null ? $list : max(0, $price);
        $modified = $price !== $list;
        if ($modified && trim((string) $reason) === '') {
            throw new \DomainException("Give a reason for the price change on the loose box of {$box->product->name}.");
        }
        $total = $whole ? $price : $price * $qty;

        $sale->items()->create([
            'product_id'                => $box->product_id,
            'box_id'                    => $box->id,
            'quantity_sold'             => $qty,
            'is_full_box'               => false,
            // The whole loose box is one unit, priced like a pack: price per "box", qty in pieces
            'sell_unit_name'            => $whole ? 'Loose box' : null,
            'sell_unit_size'            => $whole ? $qty : null,
            'original_unit_price'       => $list,
            'actual_unit_price'         => $price,
            'line_total'                => $total,
            'price_was_modified'        => $modified,
            'price_modification_reason' => $modified ? $reason : null,
        ]);

        $box->consumeItems($qty, "Loose box sale: {$sale->sale_number}", $sale->id, 'sale');

        return [$total, $modified];
    }
}
