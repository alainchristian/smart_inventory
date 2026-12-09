<?php

namespace App\Services\Inventory;

use App\Enums\DispositionType;
use App\Enums\LocationType;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Returned items and damaged goods are recorded per product, not per event:
 * while a record waits for a decision, more pieces of the same product, at the
 * same place, in the same condition and from the same kind of source are added
 * to it. Every addition is kept in damaged_good_sources (which return line or
 * which entry, how many, what value), so nothing is lost by aggregating.
 *
 * A record that holds a specific box (transfer damage) or that was already
 * decided never takes more pieces; a new record starts instead.
 */
class DamagedGoodsLedger
{
    /**
     * @param array{source_type:string, source_id?:?int, return_item_id?:?int, condition?:string, description?:?string, photo?:?string} $src
     */
    public function add(Product $product, LocationType $where, int $locationId, int $quantity, int $value, User $by, array $src): DamagedGood
    {
        $condition = $src['condition'] ?? 'damaged';
        $type      = $src['source_type'];
        $cause     = $src['cause'] ?? null;

        return DB::transaction(function () use ($product, $where, $locationId, $quantity, $value, $by, $src, $condition, $type, $cause) {
            $record = DamagedGood::where('product_id', $product->id)
                ->where('location_type', $where)->where('location_id', $locationId)
                ->where('source_type', $type)
                ->where('condition', $condition)
                ->when($cause, fn ($q) => $q->where('damage_cause', $cause), fn ($q) => $q->whereNull('damage_cause'))
                ->where('disposition', DispositionType::PENDING)
                ->whereNull('box_id')->whereNull('split_from_id')
                ->lockForUpdate()->orderBy('id')->first();

            if ($record) {
                $photos = $record->photos ?? [];
                if (! empty($src['photo'])) {
                    $photos[] = $src['photo'];
                }
                $record->forceFill([
                    'quantity_damaged' => (int) $record->quantity_damaged + $quantity,
                    'estimated_loss'   => (int) $record->estimated_loss + $value,
                    'photos'           => $photos ?: null,
                ])->save();
            } else {
                $record = DamagedGood::create([
                    'damage_reference'   => $this->reference($type, $condition),
                    'condition'          => $condition,
                    'return_item_id'     => $src['return_item_id'] ?? null,
                    'source_type'        => $type,
                    'damage_cause'       => $cause,
                    'source_id'          => $src['source_id'] ?? null,
                    'product_id'         => $product->id,
                    'quantity_damaged'   => $quantity,
                    'box_id'             => null,
                    'location_type'      => $where,
                    'location_id'        => $locationId,
                    'disposition'        => DispositionType::PENDING,
                    'damage_description' => ($src['description'] ?? null) ?: 'No description given',
                    'photos'             => ! empty($src['photo']) ? [$src['photo']] : null,
                    'estimated_loss'     => $value,
                    'recorded_by'        => $by->id,
                    'recorded_at'        => now(),
                ]);
            }

            DB::table('damaged_good_sources')->insert([
                'damaged_good_id' => $record->id,
                'source_type'     => $type,
                'source_id'       => $src['source_id'] ?? null,
                'return_item_id'  => $src['return_item_id'] ?? null,
                'quantity'        => $quantity,
                'value'           => $value,
                'note'            => $src['description'] ?? null,
                'recorded_by'     => $by->id,
                'recorded_at'     => now(),
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);

            return $record;
        });
    }

    /**
     * One-off: waiting records that would have been one record under the rule
     * above are merged into the oldest of them. The others keep their history:
     * their source rows move over, they are emptied (0 pieces, 0 value, so no
     * figure counts them twice) and soft-deleted with a note.
     *
     * @return int records merged away
     */
    public static function mergeWaiting(): int
    {
        $merged = 0;
        $groups = DB::table('damaged_goods')
            ->whereNull('deleted_at')->where('disposition', 'pending')
            ->whereIn('source_type', ['return', 'manual'])
            ->whereNull('box_id')->whereNull('split_from_id')->whereNull('clearance_price')
            ->where('quantity_damaged', '>', 0)
            ->groupBy('product_id', 'location_type', 'location_id', 'source_type', 'condition')
            ->havingRaw('COUNT(*) > 1')
            ->get(['product_id', 'location_type', 'location_id', 'source_type', 'condition']);

        foreach ($groups as $g) {
            DB::transaction(function () use ($g, &$merged) {
                $rows = DamagedGood::where('product_id', $g->product_id)->where('location_type', $g->location_type)
                    ->where('location_id', $g->location_id)->where('source_type', $g->source_type)->where('condition', $g->condition)
                    ->where('disposition', 'pending')->whereNull('box_id')->whereNull('split_from_id')->whereNull('clearance_price')
                    ->where('quantity_damaged', '>', 0)->orderBy('id')->lockForUpdate()->get();
                $keep = $rows->shift();
                if (! $keep || $rows->isEmpty()) {
                    return;
                }
                $photos = $keep->photos ?? [];
                foreach ($rows as $r) {
                    DB::table('damaged_good_sources')->where('damaged_good_id', $r->id)->update(['damaged_good_id' => $keep->id]);
                    $photos = array_merge($photos, $r->photos ?? []);
                    $keep->quantity_damaged = (int) $keep->quantity_damaged + (int) $r->quantity_damaged;
                    $keep->estimated_loss   = (int) $keep->estimated_loss + (int) $r->estimated_loss;
                    $keep->pieces_recovered = (int) $keep->pieces_recovered + (int) $r->pieces_recovered;
                    $keep->loss_recovered   = (int) $keep->loss_recovered + (int) $r->loss_recovered;
                    $r->forceFill([
                        'quantity_damaged'  => 0, 'estimated_loss' => 0, 'pieces_recovered' => 0, 'loss_recovered' => 0,
                        'disposition_notes' => "Merged into {$keep->damage_reference}",
                    ])->save();
                    $r->delete();
                    $merged++;
                }
                $keep->photos = $photos ?: null;
                $keep->recorded_at = $rows->push($keep)->min('recorded_at');
                $keep->save();
            });
        }

        return $merged;
    }

    private function reference(string $type, string $condition): string
    {
        $prefix = $type === 'return' ? ($condition === 'good' ? 'RG' : 'RD') : 'DG';

        do {
            $ref = $prefix . '-' . business_today()->format('Ymd') . '-' . strtoupper(Str::random(5));
        } while (DamagedGood::withTrashed()->where('damage_reference', $ref)->exists());

        return $ref;
    }
}
