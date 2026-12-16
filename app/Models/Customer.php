<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'phone', 'email', 'notes',
        'total_credit_given', 'total_repaid', 'outstanding_balance',
        'last_purchase_at', 'last_credit_at', 'last_repayment_at',
        'registered_by', 'shop_id',
    ];

    protected $casts = [
        'total_credit_given'  => 'integer',
        'total_repaid'        => 'integer',
        'outstanding_balance' => 'integer',
        'last_purchase_at'    => 'datetime',
        'last_credit_at'      => 'datetime',
        'last_repayment_at'   => 'datetime',
    ];

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** Credit owed per shop — see CustomerCreditLedger. */
    public function shopBalances(): HasMany
    {
        return $this->hasMany(CustomerShopBalance::class);
    }

    public function creditRepayments(): HasMany
    {
        return $this->hasMany(CreditRepayment::class);
    }

    public function writeoffs(): HasMany
    {
        return $this->hasMany(CreditWriteoff::class);
    }

    public function hasOutstandingBalance(): bool
    {
        return $this->outstanding_balance > 0;
    }

    /**
     * One shape for every phone number: +250 788 123 456 → 0788123456.
     * Anything too short to be a number is kept as typed.
     */
    public static function normalisePhone(?string $phone): string
    {
        return \App\Services\Sales\OpeningCreditService::normalisePhone($phone) ?? trim((string) $phone);
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = self::normalisePhone($value);
    }

    /** Each shop has its own customers. A null shop matches nobody, not everybody. */
    public function scopeForShop(Builder $query, ?int $shopId): Builder
    {
        return $query->where('customers.shop_id', $shopId ?? 0);
    }

    /** Name or phone (partial), within one shop. */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }
        $like  = '%' . addcslashes($term, '%_\\') . '%';
        $phone = \App\Services\Sales\OpeningCreditService::normalisePhone($term);

        return $query->where(fn ($q) => $q
            ->where('customers.name', 'ilike', $like)
            ->orWhere('customers.phone', 'like', $like)
            ->when($phone, fn ($q) => $q->orWhere('customers.phone', $phone)));
    }

    /** The checkout customer list: this shop's customers only. */
    public static function search(string $query, ?int $shopId, int $limit = 10): \Illuminate\Database\Eloquent\Collection
    {
        return static::forShop($shopId)->matching($query)
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'phone', 'outstanding_balance']);
    }
}
