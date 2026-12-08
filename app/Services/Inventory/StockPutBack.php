<?php

namespace App\Services\Inventory;

use App\Enums\BoxStatus;
use App\Enums\LocationType;
use App\Models\Box;
use App\Models\BoxMovement;
use App\Models\Product;
use App\Models\User;
use App\Services\Sales\ShortBoxService;
use Illuminate\Support\Str;

/**
 * The one rule for pieces going back into stock (returned goods, good pieces
 * from damaged goods, an exchange's replacement moved back):
 *
 *  1. an optional box tried first (the exact box the pieces were taken from);
 *  2. opened boxes of the product at that location, fullest first, so each one
 *     is filled up and becomes a sealed (full) box again as soon as it can;
 *  3. an optional damaged box being put back to use;
 *  4. emptied boxes (preferred ones first, e.g. the box they were sold from);
 *  5. only then a new box. Never two opened boxes where one would do.
 *
 * A box that reaches its size becomes FULL: it is then a normal sealed box (its
 * short-box note and loose piece price are cleared).
 */
class StockPutBack
{
    /**
     * @param array{first?:?int, revive?:?int, preferEmpty?:int[], refType:string, refId:int, label:string, prefix?:string, openedNote?:?string} $o
     * @return int[] ids of the boxes the pieces went into (first one = main box)
     */
    public function put(Product $product, LocationType $where, int $locationId, int $pieces, User $by, array $o): array
    {
        if ($pieces < 1) {
            return [];
        }
        $ipb = max(1, (int) $product->items_per_box);
        $remaining = $pieces;
        $used = [];
        $seen = [];

        $here = fn () => Box::where('product_id', $product->id)
            ->where('location_type', $where)->where('location_id', $locationId)
            ->lockForUpdate();

        $fill = function (Box $box, bool $reviving = false) use (&$remaining, &$used, &$seen, $by, $o) {
            if ($remaining <= 0 || isset($seen[$box->id])) {
                return;
            }
            $seen[$box->id] = true;
            if ($reviving) {
                $box->items_remaining = 0;
            }
            $before = (int) $box->items_remaining;
            $add = min($remaining, (int) $box->items_total - $before);
            if ($add <= 0) {
                return;
            }
            $box->items_remaining = $before + $add;
            $this->settle($box, $by, $add, $o, $before);
            $used[] = $box->id;
            $remaining -= $add;
        };

        // 1. the box they came from
        if (! empty($o['first'])) {
            $b = $here()->whereKey($o['first'])->whereIn('status', [BoxStatus::PARTIAL, BoxStatus::EMPTY])->first();
            if ($b) {
                $fill($b);
            }
        }

        // 2. opened boxes, fullest first
        foreach ($here()->where('status', BoxStatus::PARTIAL)->whereColumn('items_remaining', '<', 'items_total')
                     ->orderByDesc('items_remaining')->orderBy('id')->get() as $b) {
            $fill($b);
        }

        // 3. a damaged box put back to use
        if (! empty($o['revive']) && $remaining > 0) {
            $b = $here()->whereKey($o['revive'])->where('status', BoxStatus::DAMAGED)->first();
            if ($b) {
                $fill($b, true);
            }
        }

        // 4. emptied boxes, preferred ones first
        $prefer = array_values(array_filter(array_map('intval', $o['preferEmpty'] ?? [])));
        $empties = $here()->where('status', BoxStatus::EMPTY)
            ->when($prefer, fn ($q) => $q->orderByRaw('CASE WHEN id IN (' . implode(',', $prefer) . ') THEN 0 ELSE 1 END'))
            ->orderByDesc('received_at')->orderByDesc('id')->get();
        foreach ($empties as $b) {
            $fill($b);
        }

        // 5. new boxes for what is left
        while ($remaining > 0) {
            $put = min($remaining, $ipb);
            $box = Box::create([
                'product_id'      => $product->id,
                'box_code'        => ($o['prefix'] ?? 'RTN') . '-' . strtoupper(Str::random(12)),
                'status'          => BoxStatus::PARTIAL,
                'items_total'     => $ipb,
                'items_remaining' => 0,
                'location_type'   => $where,
                'location_id'     => $locationId,
                'received_by'     => $by->id,
                'received_at'     => now(),
            ]);
            $box->items_remaining = $put;
            $this->settle($box, $by, $put, $o, 0, true);
            $used[] = $box->id;
            $remaining -= $put;
        }

        return $used;
    }

    private function settle(Box $box, User $by, int $added, array $o, int $before, bool $new = false): void
    {
        $full = (int) $box->items_remaining >= (int) $box->items_total;
        $box->status = $full ? BoxStatus::FULL : BoxStatus::PARTIAL;
        if ($full) {
            $box->loose_piece_price = null;   // a sealed box again, sold as a box
        }
        $box->save();

        $short = app(ShortBoxService::class);
        if ($full) {
            $short->clear($box);
        } elseif ($o['openedNote'] ?? null) {
            $short->noteOpened($box, $o['openedNote'], $o['refType'], (int) $o['refId']);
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
            'reference_type'     => $o['refType'],
            'reference_id'       => $o['refId'],
            'reason'             => $o['label'] . ($new ? ': new box' : ''),
            'items_moved'        => $added,
            'notes'              => "Box now holds {$box->items_remaining} of {$box->items_total} (was {$before})."
                . ($full ? ' Full again.' : ''),
        ]);
    }
}
