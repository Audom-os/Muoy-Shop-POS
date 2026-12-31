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

    /**
     * How the customer wants to pay. telegram: agreed with the shop in the chat. transfer: the shop sends a QR.
     * payway: orders from before the ways were split.
     */
    public const PAYMENTS = [...self::PAYWAY, 'payway', 'telegram', 'transfer', 'cod'];

    protected $guarded = ['id'];

    protected $hidden = ['request_key', 'telegram_chat_id', 'telegram_connection', 'khqr_message_id'];

    protected function casts(): array
    {
        return ['subtotal' => 'float', 'delivery_fee' => 'float', 'total' => 'float', 'latitude' => 'float', 'longitude' => 'float', 'distance_km' => 'float', 'customer_told_at' => 'datetime'];
    }

    /** Addresses show the order's own number. The database's number still opens links from before. */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->newQuery()->firstWhere(str_starts_with((string) $value, 'ORD-') ? 'order_no' : 'id', $value);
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

    /** new, confirmed (still to pay), paid or cancelled: the order and its sale seen as one. */
    public function progress(): string
    {
        return match (true) {
            $this->status === 'cancelled' || $this->sale?->status === 'cancelled' => 'cancelled',
            $this->status === 'new' => 'new',
            default => $this->sale?->status === 'paid' ? 'paid' : 'confirmed',
        };
    }

    /** The pin on the map, for whoever brings the order. */
    public function mapUrl(): ?string
    {
        return $this->latitude === null ? null : "https://www.google.com/maps?q={$this->latitude},{$this->longitude}";
    }

    /** For the customer who placed it. Only their browser knows the request key, which opens it again. */
    public function toPublicArray(): array
    {
        return $this->only(['request_key', 'order_no', 'name', 'phone', 'area', 'address', 'payment', 'subtotal', 'delivery_fee', 'total', 'note', 'delivery', 'latitude', 'longitude', 'distance_km'])
            + ['progress' => $this->progress(), 'items' => $this->items->map->only(['product_name', 'unit_price', 'quantity', 'line_total'])];
    }
}
