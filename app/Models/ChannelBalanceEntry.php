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

    /** Note on a count the shop manager entered while closing the register. */
    public const CLOSE_NOTE = 'Counted at close';

    /** The MoMo balance the manager read off the phone when closing $session. */
    public static function recordAtClose(DailySession $session, int $amount, User $by): self
    {
        return self::updateOrCreate(
            ['shop_id' => $session->shop_id, 'channel' => 'momo', 'kind' => 'count',
             'entry_date' => \Carbon\Carbon::parse($session->session_date)->toDateString(), 'note' => self::CLOSE_NOTE],
            ['amount' => $amount, 'recorded_by' => $by->id],
        );
    }

    /** A reopened day's close count no longer stands; the day is closed again later. */
    public static function forgetAtClose(DailySession $session): void
    {
        self::where('shop_id', $session->shop_id)->where('channel', 'momo')->where('kind', 'count')
            ->where('entry_date', \Carbon\Carbon::parse($session->session_date)->toDateString())
            ->where('note', self::CLOSE_NOTE)->get()->each->delete();
    }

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
