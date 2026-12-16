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

    /** One clearance line inside a sale being built. Price comes from the record. Returns the line total. */
    public function sellInSale(Sale $sale, int $damagedGoodId, int $qty, int $shopId): int
    {
        $dg = DamagedGood::with('product')->whereKey($damagedGoodId)->lockForUpdate()->first();

        if (! $dg || (int) $dg->location_id !== $shopId || $dg->location_type?->value !== 'shop'
            || $dg->disposition !== DispositionType::DISCOUNT_SALE || (int) $dg->clearance_qty_left < 1) {
            throw new \DomainException('That clearance item is no longer on sale. Remove it from the cart.');
        }
        if ($qty < 1 || $qty > (int) $dg->clearance_qty_left) {
            throw new \DomainException("Only {$dg->clearance_qty_left} of {$dg->product->name} left on clearance.");
        }

        $price = (int) $dg->clearance_price;
        $total = $price * $qty;

        $sale->items()->create([
            'product_id'          => $dg->product_id,
            'box_id'              => null,
            'damaged_good_id'     => $dg->id,
            'quantity_sold'       => $qty,
            'is_full_box'         => false,
            'special_kind'        => self::KIND,
            'original_unit_price' => (int) $dg->product->selling_price,
            'actual_unit_price'   => $price,
            'line_total'          => $total,
            'price_was_modified'  => false,
        ]);

        $dg->forceFill(['clearance_qty_left' => (int) $dg->clearance_qty_left - $qty])->save();

        AuditLogger::log([
            'action' => 'damaged_clearance_sold', 'module' => 'sales', 'entity_type' => 'DamagedGood',
            'entity_id' => $dg->id, 'entity_identifier' => $dg->damage_reference,
            'new_values' => ['sale_number' => $sale->sale_number, 'quantity' => $qty, 'total' => $total],
            'details' => ['shop_id' => $shopId, 'product' => $dg->product->name],
        ]);

        return $total;
    }
}
