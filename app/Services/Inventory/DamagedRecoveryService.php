<?php

namespace App\Services\Inventory;

use App\Enums\DispositionType;
use App\Models\Box;
use App\Models\DamagedGood;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;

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
    public function recover(DamagedGood $record, int $pieces, User $by, ?string $note = null, bool $notify = true): DamagedGood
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
            // Pieces that never left the boxes (older records) are simply kept
            $stillThere = min($pieces, (int) $record->pieces_in_stock);
            $toPutBack  = $pieces - $stillThere;
            $box = match (true) {
                $toPutBack === 0       => null,
                (bool) $record->return_item_id => app(\App\Services\Returns\ReturnService::class)->restockReturnedGoods($record, $toPutBack, $by),
                default                => $this->putBack($record, $toPutBack, $by),
            };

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
                'recovered_box_id' => $box?->id ?? $record->recovered_box_id,
                'pieces_in_stock'  => (int) $record->pieces_in_stock - $stillThere,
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
                    'box_code' => $box?->box_code,
                    'note'     => $note ?: null,
                ] + ($record->location_type->value === 'shop'
                    ? ['shop_id' => (int) $record->location_id]
                    : ['warehouse_id' => (int) $record->location_id]),
            ]);

            return $record;
        });

        if ($notify) {
            app(DamageDecisions::class)->notifyOwners($record, $by, "{$pieces} back in stock");
        }

        return $record;
    }

    /**
     * Through the one put-back rule (StockPutBack): opened boxes of the product
     * at that place are filled first, then the damaged box itself, then the box
     * earlier pieces went to, else a new box.
     */
    private function putBack(DamagedGood $record, int $pieces, User $by): Box
    {
        $ids = app(StockPutBack::class)->put($record->product, $record->location_type, (int) $record->location_id, $pieces, $by, [
            'revive'      => $record->box_id,
            'preferEmpty' => array_filter([$record->recovered_box_id]),
            'refType'     => 'damaged_good',
            'refId'       => $record->id,
            'label'       => "Good pieces back from {$record->damage_reference}",
            'prefix'      => 'RCV',
            'openedNote'  => "Good pieces from damaged goods {$record->damage_reference}",
        ]);

        return Box::findOrFail($ids[0]);
    }
}
