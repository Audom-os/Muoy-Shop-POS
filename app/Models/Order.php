<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order from the website. It becomes a Sale when staff accept it. */
class Order extends Model
{
    public const AREAS = ['siem_reap', 'province'];

    /** Ways to pay on ABA PayWay, by PayWay's own names. */
    public const PAYWAY = ['abapay_khqr', 'cards', 'alipay', 'wechat'];

    /** How the customer wants to pay. transfer: the shop sends a QR. payway: orders from before the ways were split. */
    public const PAYMENTS = [...self::PAYWAY, 'payway', 'transfer', 'cod'];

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
