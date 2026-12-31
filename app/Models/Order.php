<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order from the website. It becomes a Sale when staff accept it. */
class Order extends Model
{
    public const AREAS = ['siem_reap', 'province'];

    /** How the customer wants to pay: the shop's PayWay link, a QR sent by the shop, or cash on delivery. */
    public const PAYMENTS = ['payway', 'transfer', 'cod'];

    protected $guarded = ['id'];

    protected $hidden = ['request_key'];

    protected function casts(): array
    {
        return ['subtotal' => 'float', 'delivery_fee' => 'float', 'total' => 'float'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What the customer who placed it gets back. */
    public function toPublicArray(): array
    {
        return $this->only(['order_no', 'name', 'phone', 'area', 'address', 'payment', 'subtotal', 'delivery_fee', 'total', 'note'])
            + ['items' => $this->items->map->only(['product_name', 'unit_price', 'quantity', 'line_total'])];
    }
}
