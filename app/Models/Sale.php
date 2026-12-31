<?php

namespace App\Models;

use App\Models\Concerns\HidesCostFromStaff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use HidesCostFromStaff;

    public const CHANNELS = ['shop', 'facebook', 'telegram', 'tiktok', 'phone', 'website'];

    /** KHQR is one choice, stored as "aba". "acleda" is on older sales and in Telegram buttons sent before. */
    public const KHQR = ['aba', 'acleda'];

    /** Ways money is received. */
    public const PAYMENTS = ['cash', ...self::KHQR];

    protected $guarded = ['id'];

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('sales.status', '!=', 'cancelled');
    }
}
