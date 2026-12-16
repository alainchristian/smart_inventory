<?php

namespace App\Models;

use App\Enums\DispositionType;
use App\Enums\LocationType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DamagedGood extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'damage_reference',
        'source_type',
        'damage_cause',
        'source_id',
        'product_id',
        'quantity_damaged',
        'box_id',
        'location_type',
        'location_id',
        'disposition',
        'disposition_decided_by',
        'disposition_decided_at',
        'disposition_notes',
        'damage_description',
        'photos',
        'estimated_loss',
        'recorded_by',
        'recorded_at',
        'clearance_price',
        'clearance_qty_left',
        'pieces_recovered',
        'loss_recovered',
        'recovered_box_id',
        'recovered_by',
        'recovered_at',
        'condition',
        'return_item_id',
        'split_from_id',
        'stock_return_id',
        'repair_sent_at',
        'repair_returned_at',
        'repair_cost',
        'repair_notes',
        'supplier_name',
        'claim_status',
        'claim_amount',
        'claim_pieces',
        'claim_settled_at',
        'claim_settled_by',
        'claim_notes',
    ];

    protected $casts = [
        'location_type' => LocationType::class,
        'disposition' => DispositionType::class,
        'quantity_damaged' => 'integer',
        'estimated_loss' => 'integer',
        'photos' => 'array',
        'disposition_decided_at' => 'datetime',
        'recorded_at' => 'datetime',
        'recovered_at' => 'datetime',
        'pieces_recovered' => 'integer',
        'loss_recovered' => 'integer',
        'repair_sent_at' => 'datetime',
        'repair_returned_at' => 'datetime',
        'repair_cost' => 'integer',
        'claim_amount' => 'integer',
        'claim_pieces' => 'integer',
        'claim_settled_at' => 'datetime',
    ];

    // Relationships
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class);
    }

    public function location(): MorphTo
    {
        return $this->morphTo('location', 'location_type', 'location_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function dispositionDecidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposition_decided_by');
    }

    public function stockReturn(): BelongsTo
    {
        return $this->belongsTo(StockReturn::class);
    }

    /** At the repairer: sent for repair and not back yet. */
    public function isAtRepair(): bool
    {
        return $this->disposition === DispositionType::REPAIR && $this->repair_returned_at === null;
    }

    /** Returned to the supplier and the claim is not settled yet. */
    public function hasOpenClaim(): bool
    {
        return $this->disposition === DispositionType::RETURN_TO_SUPPLIER && $this->claim_status === 'open';
    }

    /** Return line ids whose photos belong to this record (through its sources). */
    public function photoIds(): array
    {
        $lines = \Illuminate\Support\Facades\DB::table('damaged_good_sources')
            ->where('damaged_good_id', $this->split_from_id ?: $this->id)->whereNotNull('return_item_id')->pluck('return_item_id');

        return \Illuminate\Support\Facades\DB::table('damage_photos')
            ->where(fn ($q) => $q->whereIn('return_item_id', $lines)->orWhere('damaged_good_id', $this->id))
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function recoveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recovered_by');
    }

    public function returnItem(): BelongsTo
    {
        return $this->belongsTo(ReturnItem::class);
    }

    /** Why stock is lost, as the page names it. Transfers imply their own cause. */
    public const CAUSES = [
        'broken'          => 'Broken in store',
        'expired'         => 'Expired',
        'theft'           => 'Missing / stolen',
        'transit_damage'  => 'Damaged in transit',
        'lost_in_transit' => 'Lost in transit',
        'other'           => 'Other',
    ];

    public function cause(): string
    {
        return match ($this->source_type) {
            'transfer'      => 'transit_damage',
            'transfer_lost' => 'lost_in_transit',
            default         => array_key_exists((string) $this->damage_cause, self::CAUSES) ? $this->damage_cause : 'other',
        };
    }

    public function causeLabel(): string
    {
        return self::CAUSES[$this->cause()];
    }

    /** Pieces that came back in a return (good or damaged): owner or that shop decides. */
    public function isReturned(): bool
    {
        return $this->source_type === 'return';
    }

    /** A returned piece in good condition (not damaged), waiting for a decision. */
    public function isGoodReturn(): bool
    {
        return $this->isReturned() && $this->condition === 'good';
    }

    // Helper methods
    public function hasDisposition(): bool
    {
        return $this->disposition !== DispositionType::PENDING;
    }

    public function isPending(): bool
    {
        return $this->disposition === DispositionType::PENDING;
    }

    // Scopes
    public function scopeAtLocation($query, LocationType $locationType, int $locationId)
    {
        return $query->where('location_type', $locationType)
                    ->where('location_id', $locationId);
    }

    // ── What counts as a loss in the loss reports ──
    //
    // Damage from anywhere else always counts. Returned goods don't when the
    // customer was refunded (the refund IS the loss). When they were EXCHANGED,
    // good products left the shop for them and no refund shows it, so the pieces
    // count once they are written off, disposed of, sold as is or sent back to
    // the supplier, or were damaged to begin with. A record can hold refunded and
    // exchanged pieces together: it counts the exchanged share, by value.

    private const LOST_SQL = "((damaged_goods.condition = 'damaged' AND damaged_goods.disposition <> 'restocked')
        OR damaged_goods.disposition IN ('write_off', 'dispose', 'discount_sale', 'return_to_supplier'))";

    private const EXCHANGE_SOURCES_SQL = "FROM damaged_good_sources s JOIN returns r ON r.id = s.source_id AND s.source_type = 'return'
        WHERE s.damaged_good_id = COALESCE(damaged_goods.split_from_id, damaged_goods.id)";

    /** Value of one record that the loss reports count. */
    public const LOSS_VALUE_SQL = "(CASE WHEN damaged_goods.source_type <> 'return' THEN damaged_goods.estimated_loss
        ELSE ROUND(damaged_goods.estimated_loss * COALESCE((SELECT SUM(s.value) FILTER (WHERE r.is_exchange)::numeric / NULLIF(SUM(s.value), 0) "
        . self::EXCHANGE_SOURCES_SQL . "), 0)) END)";

    /** Records that belong in a loss figure at all. */
    public function scopeCountsAsLoss($query)
    {
        return $query->where(fn ($q) => $q->where('damaged_goods.source_type', '!=', 'return')
            ->orWhereRaw(self::LOST_SQL . ' AND EXISTS (SELECT 1 ' . self::EXCHANGE_SOURCES_SQL . ' AND r.is_exchange)'));
    }

    public function scopePendingDisposition($query)
    {
        return $query->where('disposition', DispositionType::PENDING);
    }

    public function scopeByDisposition($query, DispositionType $disposition)
    {
        return $query->where('disposition', $disposition);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('recorded_at', '>=', now()->subDays($days));
    }
}
