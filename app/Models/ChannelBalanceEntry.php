<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A MoMo / bank balance fact the shop can't see: a real balance (count), money
 * the owner took out directly, or a signed adjustment. Read by MoneyTrailService.
 */
class ChannelBalanceEntry extends Model
{
    use SoftDeletes;

    public const CHANNELS = ['momo' => 'Mobile money', 'bank' => 'Bank / card'];
    public const KINDS    = [
        'count'            => 'Real balance',
        'owner_withdrawal' => 'Owner withdrew directly',
        'adjustment'       => 'Adjustment (fee, reversal…)',
    ];

    protected $fillable = ['shop_id', 'channel', 'kind', 'entry_date', 'amount', 'note', 'recorded_by'];

    protected $casts = [
        'entry_date' => 'date:Y-m-d',
        'amount'     => 'integer',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
