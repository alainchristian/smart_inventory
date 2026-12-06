<?php

namespace App\Services\Sales;

use App\Enums\BoxStatus;
use App\Models\Box;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;

/**
 * Short boxes: an opened box that is missing pieces (most often because an exchange
 * took a piece out of a sealed box). The owner can offer it for sale as ONE unit at a
 * price they set; shop managers then sell it at exactly that price, as a final sale.
 *
 * An offer belongs to the piece count it was made for (short_offer_pieces). If the box
 * changes afterwards (a loose sale, a return) the offer is simply no longer valid.
 */
class ShortBoxService
{
    public const KIND = 'short_box';
    public const UNIT_NAME = 'Short box';

    /** Opened box at a shop with pieces left but not full. */
    public function isShort(Box $box): bool
    {
        return $box->location_type?->value === 'shop'
            && $box->status === BoxStatus::PARTIAL
            && $box->items_remaining > 0
            && $box->items_remaining < $box->items_total;
    }

    /** An offer exists AND still matches the box. */
    public function isOffered(Box $box): bool
    {
        return $this->isShort($box)
            && $box->short_sale_price !== null
            && (int) $box->short_offer_pieces === (int) $box->items_remaining;
    }

    /** What the pieces left are worth at the box rate: box price × pieces / box size. */
    public function suggestedPrice(Box $box): int
    {
        $box->loadMissing('product');
        $total = max(1, (int) $box->items_total);

        return (int) round($box->product->calculateBoxPrice() * (int) $box->items_remaining / $total);
    }

    public function costOf(Box $box): int
    {
        $box->loadMissing('product');

        return (int) $box->product->purchase_price * (int) $box->items_remaining;
    }

    /** Boxes a shop can sell as one unit right now. */
    public function offeredForShop(int $shopId): Collection
    {
        return Box::with('product.category')
            ->where('location_type', 'shop')->where('location_id', $shopId)
            ->where('status', BoxStatus::PARTIAL)
            ->whereNotNull('short_sale_price')
            ->whereColumn('short_offer_pieces', 'items_remaining')
            ->where('items_remaining', '>', 0)
            ->orderBy('short_offered_at')
            ->get()
            ->filter(fn (Box $b) => $this->isShort($b) && $b->product?->is_active)
            ->values();
    }

    /** Remember WHY a box is short (called when something opens a sealed box). */
    public function noteOpened(Box $box, string $reason, string $refType, int $refId): void
    {
        if ($box->short_reason !== null) {
            return;
        }
        $box->forceFill(['short_reason' => $reason, 'short_ref_type' => $refType, 'short_ref_id' => $refId])->save();
    }

    /** Box is whole again or gone: forget the reason and any offer. */
    public function clear(Box $box): void
    {
        $box->forceFill([
            'short_reason' => null, 'short_ref_type' => null, 'short_ref_id' => null,
            'short_sale_price' => null, 'short_offer_pieces' => null, 'short_offered_by' => null, 'short_offered_at' => null,
        ])->save();
    }

    /**
     * Owner sets (or changes) the price a short box is sold at.
     *
     * @throws \DomainException
     */
    public function offer(Box $box, int $price, User $by): Box
    {
        if (! ($by->isOwner() || $by->isAdmin())) {
            throw new \DomainException('Only the owner can set the price of a short box.');
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($box, $price, $by) {
            \App\Support\RowLock::fresh($box);
            $box->load('product');

            if (! $this->isShort($box)) {
                throw new \DomainException('This box is not an opened box with pieces missing at a shop.');
            }
            $list = (int) $box->product->calculateBoxPrice();
            if ($price < 1) {
                throw new \DomainException('Enter the price for this box.');
            }
            if ($list > 0 && $price > $list) {
                throw new \DomainException('A short box can\'t cost more than a full box (' . number_format($list) . ' RWF).');
            }

            $old = $box->short_sale_price;
            $cost = $this->costOf($box);

            $box->forceFill([
                'short_sale_price'   => $price,
                'short_offer_pieces' => $box->items_remaining,
                'short_offered_by'   => $by->id,
                'short_offered_at'   => now(),
            ])->save();

            AuditLogger::log([
                'actor'             => $by,
                'action'            => 'short_box_offered',
                'module'            => 'inventory',
                'entity_type'       => 'Box',
                'entity_id'         => $box->id,
                'entity_identifier' => $box->box_code,
                'old_values'        => ['short_sale_price' => $old],
                'new_values'        => ['short_sale_price' => $price],
                'details'           => [
                    'shop_id'      => (int) $box->location_id,
                    'product'      => $box->product->name,
                    'pieces'       => (int) $box->items_remaining,
                    'box_size'     => (int) $box->items_total,
                    'reason'       => $box->short_reason,
                    'below_cost'   => $price < $cost,
                    'cost'         => $cost,
                ],
                'severity'          => $price < $cost ? 'warning' : 'info',
            ]);

            return $box;
        });
    }

    /** Take the offer back (the box then sells loose like any opened box). */
    public function withdraw(Box $box, User $by): Box
    {
        if (! ($by->isOwner() || $by->isAdmin())) {
            throw new \DomainException('Only the owner can withdraw a short box offer.');
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($box, $by) {
            \App\Support\RowLock::fresh($box);
            if ($box->short_sale_price === null) {
                return $box;
            }
            $old = $box->short_sale_price;
            $box->forceFill(['short_sale_price' => null, 'short_offer_pieces' => null, 'short_offered_by' => null, 'short_offered_at' => null])->save();

            AuditLogger::log([
                'actor'             => $by,
                'action'            => 'short_box_withdrawn',
                'module'            => 'inventory',
                'entity_type'       => 'Box',
                'entity_id'         => $box->id,
                'entity_identifier' => $box->box_code,
                'old_values'        => ['short_sale_price' => $old],
                'new_values'        => ['short_sale_price' => null],
                'details'           => ['shop_id' => (int) $box->location_id],
            ]);

            return $box;
        });
    }

    /**
     * Sell the box as one line inside a sale being built. The price comes from the
     * box's own offer, never from the browser. Returns the line total.
     *
     * @throws \DomainException
     */
    public function sellInSale(Sale $sale, int $boxId, int $shopId): int
    {
        $box = Box::with('product')->whereKey($boxId)->lockForUpdate()->first();

        if (! $box || (int) $box->location_id !== $shopId || ! $this->isOffered($box)) {
            throw new \DomainException('That short box is no longer on offer (it was sold, changed or withdrawn). Remove it from the cart.');
        }

        $product = $box->product;
        $pieces  = (int) $box->items_remaining;
        $price   = (int) $box->short_sale_price;

        $sale->items()->create([
            'product_id'          => $product->id,
            'box_id'              => $box->id,
            'quantity_sold'       => $pieces,
            'is_full_box'         => false,
            // Same shape as a pack line (Dozen…): quantity in pieces, prices per "pack"
            'sell_unit_name'      => self::UNIT_NAME,
            'sell_unit_size'      => $pieces,
            'special_kind'        => self::KIND,
            'original_unit_price' => $this->suggestedPrice($box),
            'actual_unit_price'   => $price,
            'line_total'          => $price,
            'price_was_modified'  => false,     // pre-approved by the owner: not a price override
        ]);

        $box->consumeItems($pieces, "Short box sale: {$sale->sale_number}", $sale->id, 'sale');
        $this->clear($box->fresh());

        AuditLogger::log([
            'action'            => 'short_box_sold',
            'module'            => 'sales',
            'entity_type'       => 'Box',
            'entity_id'         => $box->id,
            'entity_identifier' => $box->box_code,
            'new_values'        => ['sale_number' => $sale->sale_number, 'price' => $price],
            'details'           => [
                'shop_id' => $shopId, 'product' => $product->name, 'pieces' => $pieces,
                'box_size' => (int) $box->items_total, 'reason' => $box->short_reason,
            ],
        ]);

        return $price;
    }
}
