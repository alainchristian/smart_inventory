<?php

namespace App\Services\Inventory;

use App\Enums\DispositionType;
use App\Models\DamagedGood;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Sales\ClearanceService;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;

/**
 * Decide a waiting record in one step, split across outcomes, e.g. 5 back in
 * stock, 3 sold as is at 300 RWF, 2 dismissed; anything not decided keeps
 * waiting. Each outcome other than "back in stock" is split off into its own
 * record (split_from_id = the waiting record, value in proportion), so every
 * report keeps reading quantity_damaged / estimated_loss per record.
 */
class DamagedDecisionService
{
    /** Outcomes in the order they are applied; recover = back in stock. */
    public const OUTCOMES = ['recover', 'sent_to_warehouse', 'discount_sale', 'write_off', 'return_to_supplier', 'repair', 'dispose'];

    public const LABELS = [
        'recover'            => 'back in stock',
        'sent_to_warehouse'  => 'sent to the warehouse',
        'discount_sale'      => 'sold as is',
        'write_off'          => 'dismissed',
        'return_to_supplier' => 'back to the supplier',
        'repair'             => 'sent for repair',
        'dispose'            => 'disposed of',
    ];

    /**
     * @param array<string,int> $parts outcome => pieces
     * @return array<string,int> what was decided
     * @throws \DomainException
     */
    public function decide(DamagedGood $record, array $parts, User $by, ?int $clearancePrice = null, ?string $note = null, ?string $supplier = null): array
    {
        $parts = collect(self::OUTCOMES)->mapWithKeys(fn ($k) => [$k => max(0, (int) ($parts[$k] ?? 0))])->filter()->all();
        if ($parts === []) {
            throw new \DomainException('Enter how many pieces go to at least one outcome.');
        }
        $rules = app(DamageDecisions::class);
        foreach (array_keys($parts) as $k) {
            $rules->assertCanDecide($by, $record, $k);
        }
        if (isset($parts['discount_sale']) && (int) $clearancePrice < 1) {
            throw new \DomainException('Enter the price per piece for what is sold as is.');
        }

        DB::transaction(function () use ($record, $parts, $by, $clearancePrice, $note, $supplier) {
            RowLock::fresh($record);
            if (! $record->isPending()) {
                throw new \DomainException('This record has already been decided.');
            }
            $total = (int) $record->quantity_damaged;
            if (array_sum($parts) > $total) {
                throw new \DomainException('That is ' . array_sum($parts) . " pieces; only {$total} are waiting.");
            }

            foreach ($parts as $outcome => $n) {
                if ($outcome === 'recover') {
                    app(DamagedRecoveryService::class)->recover($record, $n, $by, $note, notify: false);
                    $record->refresh();
                    continue;
                }

                $target = $n === (int) $record->quantity_damaged ? $record : $this->splitOff($record, $n);

                if ($outcome === 'discount_sale') {
                    app(ClearanceService::class)->offer($target, (int) $clearancePrice, $n, $by, notify: false);
                    if ($note) {
                        $target->forceFill(['disposition_notes' => $note])->save();
                    }
                } else {
                    $extra = match ($outcome) {
                        'repair'             => ['repair_sent_at' => now(), 'repair_returned_at' => null],
                        'return_to_supplier' => ['claim_status' => 'open',
                            'supplier_name' => trim((string) $supplier) ?: ($target->product?->supplier ?: null)],
                        'sent_to_warehouse'  => ['stock_return_id' => $this->sendToWarehouse($target, $n, $by)->id],
                        default              => [],
                    };
                    app(DamagedStock::class)->settle($target, $n, $by);
                    $target->forceFill([
                        'disposition'            => DispositionType::from($outcome),
                        'disposition_decided_by' => $by->id,
                        'disposition_decided_at' => now(),
                        'disposition_notes'      => $note ?: null,
                    ] + $extra)->save();
                    AuditLogger::log([
                        'actor' => $by, 'action' => 'disposition_decided', 'module' => 'inventory',
                        'entity_type' => 'DamagedGood', 'entity_id' => $target->id, 'entity_identifier' => $target->damage_reference,
                        'old_values' => ['disposition' => 'pending'],
                        'new_values' => ['disposition' => $outcome, 'quantity' => $n, 'value' => (int) $target->estimated_loss],
                        'details'    => ['note' => $note ?: null] + $this->where($target),
                    ]);
                }
                $record->refresh();
            }
        });

        $text = collect($parts)->map(fn ($n, $k) => "{$n} " . self::LABELS[$k]
            . ($k === 'discount_sale' ? ' at ' . number_format((int) $clearancePrice) . ' RWF a piece' : ''))->implode(', ');
        $rules->notifyOwners($record->fresh(), $by, $text);

        return $parts;
    }

    /** The pieces travel to the shop's warehouse as a stock return; they join its stock on receipt. */
    private function sendToWarehouse(DamagedGood $target, int $pieces, User $by): \App\Models\StockReturn
    {
        if ($target->location_type?->value !== 'shop') {
            throw new \DomainException('Only pieces held at a shop can be sent to the warehouse.');
        }
        if ($target->condition === 'damaged') {
            throw new \DomainException('Damaged pieces can\'t go into the warehouse\'s stock: repair, sell as is or dismiss them.');
        }
        $target->loadMissing('product');

        return app(StockReturnService::class)->sendPieces(
            \App\Models\Shop::findOrFail($target->location_id), $target->product, $pieces,
            "Returned items {$target->damage_reference}", $by
        );
    }

    /**
     * Back from repair: the pieces wait again (condition "repaired") for a new
     * decision: back in stock, sell as is, dismiss… Owner or that shop's manager.
     *
     * @throws \DomainException
     */
    public function backFromRepair(DamagedGood $record, User $by, ?int $cost = null, ?string $note = null): DamagedGood
    {
        $mayDo = $by->isOwner() || $by->isAdmin()
            || ($by->isShopManager() && $record->location_type?->value === 'shop' && (int) $record->location_id === (int) $by->location_id);
        if (! $mayDo) {
            throw new \DomainException('Only the owner or the shop holding these pieces can record them back from repair.');
        }

        DB::transaction(function () use ($record, $by, $cost, $note) {
            RowLock::fresh($record);
            if (! $record->isAtRepair()) {
                throw new \DomainException('These pieces are not at repair.');
            }
            $record->forceFill([
                'disposition'            => DispositionType::PENDING,
                'condition'              => 'repaired',
                'repair_returned_at'     => now(),
                'repair_cost'            => $cost !== null ? max(0, $cost) : null,
                'repair_notes'           => $note ?: null,
                'disposition_decided_by' => null,
                'disposition_decided_at' => null,
            ])->save();

            AuditLogger::log([
                'actor' => $by, 'action' => 'damaged_back_from_repair', 'module' => 'inventory',
                'entity_type' => 'DamagedGood', 'entity_id' => $record->id, 'entity_identifier' => $record->damage_reference,
                'old_values' => ['disposition' => 'repair'],
                'new_values' => ['disposition' => 'pending', 'condition' => 'repaired', 'repair_cost' => $cost],
                'details'    => ['note' => $note ?: null, 'pieces' => (int) $record->quantity_damaged] + $this->where($record),
            ]);
        });

        app(DamageDecisions::class)->notifyOwners($record->fresh(), $by, 'back from repair'
            . ($cost ? ' (cost ' . number_format($cost) . ' RWF)' : '') . ', waiting for a decision');

        return $record->fresh();
    }

    /**
     * Settle a supplier claim (owner only): credited (an amount off the loss),
     * replaced (that many pieces come back into stock at the record's place), or
     * rejected (stays a loss).
     *
     * @throws \DomainException
     */
    public function settleClaim(DamagedGood $record, string $result, User $by, int $amount = 0, int $pieces = 0, ?string $note = null): DamagedGood
    {
        if (! ($by->isOwner() || $by->isAdmin())) {
            throw new \DomainException('Only the owner settles supplier claims.');
        }
        if (! in_array($result, ['credited', 'replaced', 'rejected'], true)) {
            throw new \DomainException('Choose how the supplier settled.');
        }

        DB::transaction(function () use ($record, $result, $by, $amount, $pieces, $note) {
            RowLock::fresh($record);
            $record->load('product');
            if (! $record->hasOpenClaim()) {
                throw new \DomainException('This claim is already settled.');
            }
            $loss = (int) $record->estimated_loss;
            $qty  = (int) $record->quantity_damaged;
            $back = 0;

            if ($result === 'credited') {
                if ($amount < 1) {
                    throw new \DomainException('Enter the amount the supplier credited.');
                }
                $back = min($amount, $loss);
            } elseif ($result === 'replaced') {
                if ($pieces < 1 || $pieces > $qty) {
                    throw new \DomainException("Enter between 1 and {$qty} replaced pieces.");
                }
                $back = $pieces === $qty ? $loss : (int) round($loss * $pieces / max(1, $qty));
                $box = app(StockPutBack::class)->put($record->product, $record->location_type, (int) $record->location_id, $pieces, $by, [
                    'refType' => 'damaged_good', 'refId' => $record->id,
                    'label'   => "Replaced by the supplier: {$record->damage_reference}", 'prefix' => 'SUP',
                ]);
                $record->forceFill(['pieces_recovered' => (int) $record->pieces_recovered + $pieces, 'recovered_box_id' => $box[0],
                    'recovered_by' => $by->id, 'recovered_at' => now()]);
            }

            $record->forceFill([
                'claim_status'     => $result,
                'claim_amount'     => $result === 'credited' ? $amount : null,
                'claim_pieces'     => $result === 'replaced' ? $pieces : null,
                'claim_settled_at' => now(),
                'claim_settled_by' => $by->id,
                'claim_notes'      => $note ?: null,
                'estimated_loss'   => $loss - $back,
                'loss_recovered'   => (int) $record->loss_recovered + $back,
            ])->save();

            AuditLogger::log([
                'actor' => $by, 'action' => 'supplier_claim_settled', 'module' => 'inventory',
                'entity_type' => 'DamagedGood', 'entity_id' => $record->id, 'entity_identifier' => $record->damage_reference,
                'old_values' => ['claim_status' => 'open', 'estimated_loss' => $loss],
                'new_values' => ['claim_status' => $result, 'estimated_loss' => $loss - $back, 'recovered' => $back],
                'details'    => ['supplier' => $record->supplier_name, 'amount' => $amount ?: null, 'pieces' => $pieces ?: null, 'note' => $note ?: null] + $this->where($record),
            ]);
        });

        return $record->fresh();
    }

    /** A part of a waiting record becomes its own record, with its share of the value. */
    public function splitOff(DamagedGood $record, int $pieces): DamagedGood
    {
        $total = (int) $record->quantity_damaged;
        if ($pieces < 1 || $pieces >= $total) {
            throw new \DomainException("Split between 1 and " . ($total - 1) . ' pieces.');
        }
        $share = (int) round((int) $record->estimated_loss * $pieces / $total);
        $n = DamagedGood::withTrashed()->where('split_from_id', $record->id)->count() + 1;

        $child = $record->replicate([
            'damage_reference', 'pieces_recovered', 'loss_recovered', 'recovered_box_id', 'recovered_by', 'recovered_at',
            'clearance_price', 'clearance_qty_left', 'pieces_in_stock',
        ]);
        $counted = min($pieces, (int) $record->pieces_in_stock);
        $child->forceFill([
            'damage_reference' => mb_substr($record->damage_reference, 0, 44) . '-' . $n,
            'quantity_damaged' => $pieces,
            'estimated_loss'   => $share,
            'split_from_id'    => $record->id,
            'box_id'           => null,
            'pieces_in_stock'  => $counted,
        ])->save();

        $record->forceFill([
            'pieces_in_stock'  => (int) $record->pieces_in_stock - $counted,
            'quantity_damaged' => $total - $pieces,
            'estimated_loss'   => (int) $record->estimated_loss - $share,
        ])->save();

        return $child;
    }

    private function where(DamagedGood $r): array
    {
        return $r->location_type?->value === 'warehouse'
            ? ['warehouse_id' => (int) $r->location_id]
            : ['shop_id' => (int) $r->location_id];
    }
}
