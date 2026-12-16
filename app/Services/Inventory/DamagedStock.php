<?php

namespace App\Services\Inventory;

use App\Enums\BoxStatus;
use App\Enums\LocationType;
use App\Models\Box;
use App\Models\BoxMovement;
use App\Models\DamagedGood;
use App\Models\User;
use App\Services\Sales\ShortBoxService;

/**
 * Damaged or lost pieces leave sellable stock: opened boxes first (fewest
 * pieces first), then sealed ones, oldest first.
 */
class DamagedStock
{
    /**
     * Takes up to $pieces of the record's product out of the boxes where the
     * record is. Returns how many were taken. Call inside a transaction.
     */
    public function takeOut(DamagedGood $record, int $pieces, User $by): int
    {
        if ($pieces < 1 || ! $record->location_type || ! $record->location_id) {
            return 0;
        }

        $boxes = Box::where('product_id', $record->product_id)
            ->where('location_type', $record->location_type)->where('location_id', $record->location_id)
            ->whereIn('status', [BoxStatus::PARTIAL, BoxStatus::FULL])->where('items_remaining', '>', 0)
            ->orderByRaw("CASE WHEN status = 'partial' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN status = 'partial' THEN items_remaining ELSE 0 END")
            ->orderBy('received_at')->orderBy('id')
            ->lockForUpdate()->get();

        $left = $pieces;
        foreach ($boxes as $box) {
            if ($left < 1) {
                break;
            }
            $before = (int) $box->items_remaining;
            $take = min($left, $before);
            $wasSealed = $box->status === BoxStatus::FULL;

            $box->items_remaining = $before - $take;
            $box->status = $box->items_remaining === 0 ? BoxStatus::EMPTY : BoxStatus::PARTIAL;
            $box->save();

            if ($wasSealed && $box->items_remaining > 0) {
                app(ShortBoxService::class)->noteOpened($box,
                    "Damaged pieces taken out ({$record->damage_reference})", 'damaged_good', $record->id);
            }

            BoxMovement::create([
                'box_id'             => $box->id,
                'from_location_type' => $box->location_type,
                'from_location_id'   => $box->location_id,
                'to_location_type'   => null,
                'to_location_id'     => null,
                'movement_type'      => 'damage',
                'moved_by'           => $by->id,
                'moved_at'           => now(),
                'reference_type'     => 'damaged_good',
                'reference_id'       => $record->id,
                'reason'             => "Damaged or lost: {$record->damage_reference}",
                'items_moved'        => $take,
                'notes'              => "Box now holds {$box->items_remaining} of {$box->items_total} (was {$before}).",
            ]);
            $left -= $take;
        }

        return $pieces - $left;
    }

    /**
     * For records from before damage left stock at once: when $pieces of the
     * record are decided, those still counted in the boxes come out now.
     */
    public function settle(DamagedGood $record, int $pieces, User $by): void
    {
        $due = min($pieces, (int) $record->pieces_in_stock);
        if ($due < 1) {
            return;
        }
        $this->takeOut($record, $due, $by);
        $record->forceFill(['pieces_in_stock' => (int) $record->pieces_in_stock - $due])->save();
    }
}
