<?php

namespace App\Models;

use App\Enums\ReturnReason;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReturnModel extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'returns';

    protected $fillable = [
        'return_number',
        'sale_id',
        'shop_id',
        'reason',
        'customer_name',
        'customer_phone',
        'refund_amount',
        'requested_refund',
        'refund_method',
        'is_exchange',
        'is_wrong_item',
        'is_short',
        'processed_by',
        'processed_at',
        'requested_at',
        'approved_by',
        'approved_at',
        'effects_applied_at',
        'approval_reason',
        'rejected_at',
        'rejected_by',
        'rejection_reason',
        'notes',
        'replacement_source',
        'replacement_warehouse_id',
        'fulfillment_status',
        'fulfillment_method',
        'fulfillment_transporter_id',
        'fulfillment_notes',
        'fulfillment_pickup_code',
        'fulfillment_recipient_name',
        'fulfillment_signature',
        'fulfillment_confirmed_at',
        'fulfillment_confirmed_by',
    ];

    protected $hidden = ['fulfillment_signature'];

    protected $casts = [
        'reason' => ReturnReason::class,
        'refund_amount' => 'integer',
        'requested_refund' => 'integer',
        'is_exchange' => 'boolean',
        'is_wrong_item' => 'boolean',
        'is_short' => 'boolean',
        'processed_at' => 'datetime',
        'approved_at' => 'datetime',
        'requested_at' => 'datetime',
        'effects_applied_at' => 'datetime',
        'rejected_at' => 'datetime',
        'fulfillment_confirmed_at' => 'datetime',
    ];

    // Relationships
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function replacementWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'replacement_warehouse_id');
    }

    public function fulfillmentTransporter(): BelongsTo
    {
        return $this->belongsTo(Transporter::class, 'fulfillment_transporter_id');
    }

    public function fulfillmentConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fulfillment_confirmed_by');
    }

    /** A wrong-item swap is an exchange too: no money moves. */
    public function typeLabel(): string
    {
        return match (true) {
            (bool) $this->is_short      => 'Short box',
            (bool) $this->is_wrong_item => 'Wrong item',
            (bool) $this->is_exchange   => 'Exchange',
            default                     => 'Refund',
        };
    }

    /** The replacement waits for the warehouse to hand it over. */
    public function awaitsWarehouse(): bool
    {
        return $this->fulfillment_status === 'pending';
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }

    // Helper methods
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function needsApproval(): bool
    {
        return $this->approved_at === null && $this->rejected_at === null;
    }

    public function isRejected(): bool
    {
        return $this->rejected_at !== null;
    }

    /** Waiting for the owner, with nothing done yet (stock, cash, reports). */
    public function isHeld(): bool
    {
        return $this->approved_at === null && $this->rejected_at === null && $this->effects_applied_at === null;
    }

    /** What the customer asked for / got: the held amount while pending, the paid amount after. */
    public function amount(): int
    {
        return (int) ($this->refund_amount ?: ($this->requested_refund ?? 0));
    }

    // Scopes
    public function scopeForShop($query, int $shopId)
    {
        return $query->where('shop_id', $shopId);
    }

    public function scopePendingApproval($query)
    {
        return $query->whereNull('approved_at');
    }

    public function scopeApproved($query)
    {
        return $query->whereNotNull('approved_at');
    }

    public function scopeExchanges($query)
    {
        return $query->where('is_exchange', true);
    }

    public function scopeRefunds($query)
    {
        return $query->where('is_exchange', false);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('processed_at', '>=', now()->subDays($days));
    }
}
