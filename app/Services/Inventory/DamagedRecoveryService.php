<?php

namespace App\Services\Inventory;

use App\Enums\BoxStatus;
use App\Enums\DispositionType;
use App\Models\Box;
use App\Models\BoxMovement;
use App\Models\DamagedGood;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Sales\ShortBoxService;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Damaged goods outcome "Some pieces are fine": the owner counts the good pieces
 * and they go back into stock where the record is, as an opened box (the damaged
 * box itself when it is there, else a new one). A box-only product's opened box
 * then shows under Loose boxes and sells by the piece.
 *
 * The record keeps only what is still damaged: quantity_damaged and
 * estimated_loss go down (every loss report reads those), pieces_recovered /
 * loss_recovered remember what came back. All pieces back → `restocked`.
 */
class DamagedRecoveryService
{
    /** @throws \DomainException */
    public function recover(DamagedGood $record, int $pieces, User $by, ?string $note = null): DamagedGood
    {
        app(DamageDecisions::class)->assertCanDecide($by, $record, 'recover');

        $record = DB::transaction(function () use ($record, $pieces, $by, $note) {
            RowLock::fresh($record);
            $record->load('product');

            if ($record->disposition !== DispositionType::PENDING) {
                throw new \DomainException('This record has already been decided.');
            }
            if ($record->source_type === 'transfer_lost') {
                throw new \DomainException('These boxes were lost on the road: there is nothing here to put back.');
            }
            if ($record->location_type === null || ! $record->location_id) {
                throw new \DomainException('This record has no location to put the pieces back at.');
            }
            $damaged = (int) $record->quantity_damaged;
            if ($pieces < 1 || $pieces > $damaged) {
                throw new \DomainException("Enter between 1 and {$damaged} good pieces.");
            }

            // Returned pieces go back the way the return would have put them (the box
            // they were sold from first); other records into their own / a new box.
            $box = $record->return_item_id
                ? app(\App\Services\Returns\ReturnService::class)->restockReturnedGoods($record, $pieces, $by)
                : $this->putBack($record, $pieces, $by);

            // What is no longer lost, in proportion (the last pieces take the rounding)
            $lossBack = $pieces === $damaged
                ? (int) $record->estimated_loss
                : (int) round((int) $record->estimated_loss * $pieces / max(1, $damaged));
            $allBack  = $pieces === $damaged;

            $record->forceFill([
                'quantity_damaged' => $damaged - $pieces,
                'estimated_loss'   => (int) $record->estimated_loss - $lossBack,
                'pieces_recovered' => (int) $record->pieces_recovered + $pieces,
                'loss_recovered'   => (int) $record->loss_recovered + $lossBack,
                'recovered_box_id' => $box->id,
                'recovered_by'     => $by->id,
                'recovered_at'     => now(),
            ] + ($allBack ? [
                'disposition'            => DispositionType::RESTOCKED,
                'disposition_decided_by' => $by->id,
                'disposition_decided_at' => now(),
                'disposition_notes'      => $note ?: null,
            ] : []))->save();

            AuditLogger::log([
                'actor'             => $by,
                'action'            => 'damaged_pieces_restocked',
                'module'            => 'inventory',
                'entity_type'       => 'DamagedGood',
                'entity_id'         => $record->id,
                'entity_identifier' => $record->damage_reference,
                'old_values'        => ['quantity_damaged' => $damaged],
                'new_values'        => ['quantity_damaged' => $damaged - $pieces, 'pieces_recovered' => $pieces, 'loss_recovered' => $lossBack],
                'details'           => [
                    'product'  => $record->product->name,
                    'box_code' => $box->box_code,
                    'note'     => $note ?: null,
                ] + ($record->location_type->value === 'shop'
                    ? ['shop_id' => (int) $record->location_id]
                    : ['warehouse_id' => (int) $record->location_id]),
            ]);

            return $record;
        });

        app(DamageDecisions::class)->notifyOwners($record, $by, "{$pieces} back in stock");

        return $record;
    }

    /** The damaged box itself if it is still here, then the box earlier pieces went to, else a new box. */
    private function putBack(DamagedGood $record, int $pieces, User $by): Box
    {
        $here = fn (?Box $b) => $b
            && $b->product_id === $record->product_id
            && $b->location_type === $record->location_type
            && (int) $b->location_id === (int) $record->location_id;

        $own = $record->box_id ? Box::whereKey($record->box_id)->lockForUpdate()->first() : null;
        if ($here($own) && $own->status === BoxStatus::DAMAGED) {
            $box = $own;
            $box->items_remaining = min($pieces, (int) $box->items_total);
            $added = (int) $box->items_remaining;
        } else {
            $box = $record->recovered_box_id ? Box::whereKey($record->recovered_box_id)->lockForUpdate()->first() : null;
            if ($here($box) && in_array($box->status, [BoxStatus::PARTIAL, BoxStatus::FULL], true)
                && (int) $box->items_remaining < (int) $box->items_total) {
                $room  = (int) $box->items_total - (int) $box->items_remaining;
                $added = min($room, $pieces);
                $box->items_remaining = (int) $box->items_remaining + $added;
            } else {
                $box   = $this->newBox($record, min($pieces, $this->boxSize($record)), $by);
                $added = (int) $box->items_remaining;
            }
        }

        $this->settle($box, $record, $by, $added);
        $extra = $pieces - $added;

        // More good pieces than one box holds (rare: a record spanning boxes)
        while ($extra > 0) {
            $put   = min($extra, $this->boxSize($record));
            $more  = $this->newBox($record, $put, $by);
            $this->settle($more, $record, $by, $put);
            $extra -= $put;
        }

        return $box;
    }

    private function boxSize(DamagedGood $record): int
    {
        return max(1, (int) $record->product->items_per_box);
    }

    private function newBox(DamagedGood $record, int $pieces, User $by): Box
    {
        return Box::create([
            'product_id'      => $record->product_id,
            'box_code'        => 'RCV-' . strtoupper(Str::random(12)),
            'status'          => BoxStatus::PARTIAL,
            'items_total'     => $this->boxSize($record),
            'items_remaining' => $pieces,
            'location_type'   => $record->location_type,
            'location_id'     => $record->location_id,
            'received_by'     => $by->id,
            'received_at'     => now(),
        ]);
    }

    /** Status from what it holds, a reason for opened boxes, and a movement line. */
    private function settle(Box $box, DamagedGood $record, User $by, int $added): void
    {
        $box->status = (int) $box->items_remaining >= (int) $box->items_total ? BoxStatus::FULL : BoxStatus::PARTIAL;
        $box->save();

        $short = app(ShortBoxService::class);
        if ($box->status === BoxStatus::FULL) {
            $short->clear($box);
        } else {
            $short->noteOpened($box, "Good pieces from damaged goods {$record->damage_reference}", 'damaged_good', $record->id);
        }

        BoxMovement::create([
            'box_id'             => $box->id,
            'from_location_type' => null,
            'from_location_id'   => null,
            'to_location_type'   => $box->location_type,
            'to_location_id'     => $box->location_id,
            'movement_type'      => 'return',
            'moved_by'           => $by->id,
            'moved_at'           => now(),
            'reference_type'     => 'damaged_good',
            'reference_id'       => $record->id,
            'reason'             => "Good pieces back from {$record->damage_reference}",
            'items_moved'        => $added,
            'notes'              => "Box now holds {$box->items_remaining} of {$box->items_total}.",
        ]);
    }
}
