<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'return_id',
        'product_id',
        'quantity_returned',
        'quantity_damaged',
        'quantity_good',
        'unit_price',
        'refund_amount',
        'photo_path',
        'original_sale_item_id',
        'is_replacement',
        'replacement_product_id',
        'replacement_box_id',
        'condition_notes',
        'replacement_quantity',
        'replacement_boxes',
    ];

    protected $casts = [
        'quantity_returned' => 'integer',
        'quantity_damaged' => 'integer',
        'quantity_good' => 'integer',
        'unit_price' => 'integer',
        'refund_amount' => 'integer',
        'is_replacement' => 'boolean',
        'replacement_quantity' => 'integer',
        'replacement_boxes' => 'integer',
    ];

    /** Pieces of the replacement product handed over (older rows: the returned count). */
    public function replacementPieces(): int
    {
        return (int) ($this->replacement_quantity ?? $this->quantity_returned);
    }

    /** What this line refunded (older rows only stored a per-piece price). */
    public function lineRefund(): int
    {
        return (int) ($this->attributes['refund_amount'] ?? ($this->unit_price * $this->quantity_returned));
    }

    // Relationships
    public function return(): BelongsTo
    {
        return $this->belongsTo(ReturnModel::class, 'return_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function originalSaleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'original_sale_item_id');
    }

    public function replacementProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'replacement_product_id');
    }

    public function replacementBox(): BelongsTo
    {
        return $this->belongsTo(Box::class, 'replacement_box_id');
    }

    // Helper methods
    public function getDamagePercentage(): float
    {
        if ($this->quantity_returned === 0) {
            return 0;
        }

        return ($this->quantity_damaged / $this->quantity_returned) * 100;
    }
}
