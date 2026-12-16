<?php

namespace App\Services\Sales;

use App\Enums\DispositionType;
use App\Models\DamagedGood;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\RowLock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Damaged clearance: damaged pieces the owner decided to sell cheaply (disposition
 * "discount sale"). Owner sets price per piece + how many; shops sell at that price,
 * as a final sale. The loss was already booked when the damage was recorded, so a
 * clearance sale counts as money recovered (cost 0 in profit figures).
 */
class ClearanceService
{
    public const KIND = 'damaged_clearance';
    public const MODE = 'clearance';

    public function offer(DamagedGood $dg, int $pricePerPiece, int $qty, User $by, bool $notify = true): DamagedGood
    {
        app(\App\Services\Inventory\DamageDecisions::class)->assertCanDecide($by, $dg, 'discount_sale');

        $dg = DB::transaction(function () use ($dg, $pricePerPiece, $qty, $by) {
            RowLock::fresh($dg);
            if ($dg->location_type?->value !== 'shop') {
                throw new \DomainException('Clearance sales are only possible for damaged goods held at a shop.');
            }
            if ($pricePerPiece < 1) {
                throw new \DomainException('Enter the price per piece.');
            }
            if ($qty < 1 || $qty > (int) $dg->quantity_damaged) {
                throw new \DomainException("Quantity must be between 1 and {$dg->quantity_damaged}.");
            }
            $dg->loadMissing('product');
            if ($dg->product && $pricePerPiece > (int) $dg->product->selling_price) {
                throw new \DomainException('A clearance price can\'t be higher than the normal piece price (' . number_format((int) $dg->product->selling_price) . ' RWF).');
            }

            $old = $dg->disposition?->value;
            app(\App\Services\Inventory\DamagedStock::class)->settle($dg, $qty, $by);
            $dg->forceFill([
                'disposition'            => DispositionType::DISCOUNT_SALE,
                'disposition_decided_by' => $by->id,
                'disposition_decided_at' => now(),
                'clearance_price'        => $pricePerPiece,
                'clearance_qty_left'     => $qty,
            ])->save();

            AuditLogger::log([
                'actor' => $by, 'action' => 'damaged_clearance_offered', 'module' => 'inventory',
                'entity_type' => 'DamagedGood', 'entity_id' => $dg->id, 'entity_identifier' => $dg->damage_reference,
                'old_values' => ['disposition' => $old],
                'new_values' => ['disposition' => 'discount_sale', 'price_per_piece' => $pricePerPiece, 'quantity' => $qty],
                'details' => ['shop_id' => (int) $dg->location_id, 'product' => $dg->product?->name],
            ]);

            return $dg;
        });

        if ($notify) {
            app(\App\Services\Inventory\DamageDecisions::class)->notifyOwners($dg, $by,
                "sell {$qty} as is at " . number_format($pricePerPiece) . ' RWF a piece (final sale)');
        }

        return $dg;
    }

    public function offeredForShop(int $shopId): Collection
    {
        return DamagedGood::with('product.category')
            ->where('location_type', 'shop')->where('location_id', $shopId)
            ->where('disposition', DispositionType::DISCOUNT_SALE)
            ->where('clearance_qty_left', '>', 0)->whereNotNull('clearance_price')
            ->orderBy('recorded_at')->get()
            ->filter(fn ($d) => $d->product?->is_active)->values();
    }

    /**
     * One clearance line inside a sale being built. The till shows one line per
     * product and price, so the quantity is drawn from every record on clearance
     * for that product at that price, oldest first; each keeps its own sale row.
     * Price comes from the record. Returns the line total.
     */
    public function sellInSale(Sale $sale, int $damagedGoodId, int $qty, int $shopId): int
    {
        $anchor = DamagedGood::with('product')->find($damagedGoodId);

        if (! $anchor || (int) $anchor->location_id !== $shopId || $anchor->location_type?->value !== 'shop'
            || $anchor->disposition !== DispositionType::DISCOUNT_SALE || $anchor->clearance_price === null) {
            throw new \DomainException('That clearance item is no longer on sale. Remove it from the cart.');
        }

        $price = (int) $anchor->clearance_price;
        $records = DamagedGood::where('location_type', 'shop')->where('location_id', $shopId)
            ->where('product_id', $anchor->product_id)->where('clearance_price', $price)
            ->where('disposition', DispositionType::DISCOUNT_SALE)->where('clearance_qty_left', '>', 0)
            ->orderBy('recorded_at')->orderBy('id')->lockForUpdate()->get();

        $available = (int) $records->sum('clearance_qty_left');
        if ($available < 1) {
            throw new \DomainException('That clearance item is no longer on sale. Remove it from the cart.');
        }
        if ($qty < 1 || $qty > $available) {
            throw new \DomainException("Only {$available} of {$anchor->product->name} left on clearance.");
        }

        $need = $qty;
        foreach ($records as $dg) {
            if ($need < 1) {
                break;
            }
            $take = min($need, (int) $dg->clearance_qty_left);
            $need -= $take;
            $total = $price * $take;

            $sale->items()->create([
                'product_id'          => $dg->product_id,
                'box_id'              => null,
                'damaged_good_id'     => $dg->id,
                'quantity_sold'       => $take,
                'is_full_box'         => false,
                'special_kind'        => self::KIND,
                'original_unit_price' => (int) $anchor->product->selling_price,
                'actual_unit_price'   => $price,
                'line_total'          => $total,
                'price_was_modified'  => false,
            ]);

            $dg->forceFill(['clearance_qty_left' => (int) $dg->clearance_qty_left - $take])->save();

            AuditLogger::log([
                'action' => 'damaged_clearance_sold', 'module' => 'sales', 'entity_type' => 'DamagedGood',
                'entity_id' => $dg->id, 'entity_identifier' => $dg->damage_reference,
                'new_values' => ['sale_number' => $sale->sale_number, 'quantity' => $take, 'total' => $total],
                'details' => ['shop_id' => $shopId, 'product' => $anchor->product->name],
            ]);
        }

        return $price * $qty;
    }
}
