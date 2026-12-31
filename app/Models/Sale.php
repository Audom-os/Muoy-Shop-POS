<?php

namespace App\Models;

use App\Models\Concerns\HidesCostFromStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sale extends Model
{
    use HidesCostFromStaff;

    public const CHANNELS = ['shop', 'facebook', 'telegram', 'tiktok', 'phone', 'website'];

    /** Ways money is received: cash, or one of the shop's two KHQR codes. */
    public const PAYMENTS = ['cash', 'aba', 'acleda'];

    protected $guarded = ['id'];

    /** The columns that say what the customer paid with. In riel the rate is kept, so that the invoice never changes. */
    public static function paidIn(bool $riel): array
    {
        return ['in_riel' => $riel, 'exchange_rate' => $riel ? (int) Setting::values()['exchange_rate'] : null];
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'float',
            'discount' => 'float',
            'total' => 'float',
            'cost_total' => 'float',
            'received_usd' => 'float',
            'received_khr' => 'integer',
            'exchange_rate' => 'integer',
            'in_riel' => 'boolean',
            'sold_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** What ABA's message said, when it was seen. */
    public function bankPayment(): HasOne
    {
        return $this->hasOne(BankPayment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('sales.status', '!=', 'cancelled');
    }
}
