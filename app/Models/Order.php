<?php

namespace App\Models;

use App\Support\Push;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** An order from the website. It becomes a Sale when staff accept it. */
class Order extends Model
{
    public const AREAS = ['siem_reap', 'province'];

    /** Who can bring an order to another province. What each one costs is the setting "delivery_<key>". */
    public const COURIERS = ['jt' => 'J&T', 'vireak' => 'វីរៈប៊ុនថាំ'];

    /** Written as the address when there is none in words: a pin says it, or the customer comes to the shop. */
    public const ON_THE_MAP = 'ទីតាំងលើផែនទី';

    public const AT_THE_SHOP = 'មកយកនៅហាង';

    /** For how long the KHQR code on the website can be paid. Then the customer asks for a new one. */
    public const PAY_MINUTES = 15;

    protected $guarded = ['id'];

    protected $attributes = ['discount_percent' => 0, 'discount' => 0];

    protected $hidden = ['request_key', 'telegram_chat_id', 'telegram_connection', 'khqr_message_id', 'khqr_shown_at', 'seen_at'];

    protected function casts(): array
    {
        return ['subtotal' => 'float', 'discount_percent' => 'float', 'discount' => 'float', 'delivery_fee' => 'float', 'total' => 'float', 'latitude' => 'float', 'longitude' => 'float', 'distance_km' => 'float', 'customer_told_at' => 'datetime', 'khqr_shown_at' => 'datetime', 'seen_at' => 'datetime'];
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

    /** The code is on the customer's screen, or was a moment ago while they opened their bank's app. */
    public function isBeingPaid(): bool
    {
        return $this->status === 'new' && $this->khqr_shown_at >= now()->subMinutes(self::PAY_MINUTES + 2);
    }

    /**
     * New orders whose customer has a code for exactly this much: from the website now, or in Telegram within a day.
     *
     * @param  array{currency: string, amount: int}  $money
     */
    public static function withCodeFor(array $money): Collection
    {
        return self::query()->where('status', 'new')
            ->where(fn ($q) => $q->where('khqr_shown_at', '>=', now()->subMinutes(self::PAY_MINUTES + 2))
                ->orWhere(fn ($q) => $q->whereNotNull('khqr_message_id')->where('created_at', '>=', now()->subDay())))
            ->get()->filter(fn (self $order) => BankPayment::asked($order->total, $money['currency'] === 'KHR') === $money)->values();
    }

    /**
     * The latest orders, for the sound of new ones. One rings until somebody of the shop has seen it on any device, or has settled it.
     * Money alone does not stop it: the customer may have paid before any phone asked.
     */
    public static function news(): Collection
    {
        return self::query()->latest()->latest('id')->limit(5)->get(['id', 'order_no', 'name', 'total', 'status', 'seen_at', 'user_id', 'created_at'])
            ->map(fn (self $order) => $order->only('id', 'order_no', 'name', 'total') + [
                'rings' => $order->seen_at === null && $order->user_id === null && $order->status !== 'cancelled' && $order->created_at->gt(now()->subDay()),
            ]);
    }

    /** @param  int[]  $ids */
    public static function markSeen(array $ids): void
    {
        // Not a change of the order: the lists of the shop need not look again.
        if (self::query()->whereKey($ids)->whereNull('seen_at')->toBase()->update(['seen_at' => now()])) {
            app(Push::class)->news(); // the other devices stop ringing
        }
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

    /** «តាមខេត្ត · J&T», «ក្នុងសៀមរាប · Grab 3.2 km» */
    public function deliveryText(): string
    {
        $by = match (true) {
            $this->delivery === 'grab' => 'Grab'.($this->distance_km === null ? '' : " {$this->distance_km} km"),
            default => self::COURIERS[$this->delivery] ?? '',
        };

        return ($this->area === 'siem_reap' ? 'ក្នុងសៀមរាប' : 'តាមខេត្ត').($by === '' ? '' : " · {$by}");
    }

    /** The pin on the map, for whoever brings the order. */
    public function mapUrl(): ?string
    {
        return $this->latitude === null ? null : "https://www.google.com/maps?q={$this->latitude},{$this->longitude}";
    }

    /** The invoice, once it is paid. Without who paid, what the goods cost the shop, or who sold them. */
    private function invoice(): ?array
    {
        return $this->progress() !== 'paid' ? null : $this->sale->only(['invoice_no', 'sold_at', 'status', 'payment_method', 'in_riel', 'exchange_rate', 'discount', 'total'])
            + ['customer' => ['name' => $this->name], 'items' => $this->sale->items->map->only(['id', 'product_name', 'unit_price', 'quantity', 'free_quantity', 'line_total', 'discount'])];
    }

    /** For the customer who placed it. Only their browser knows the request key, which opens it again. */
    public function toPublicArray(): array
    {
        return $this->only(['request_key', 'order_no', 'name', 'phone', 'area', 'address', 'payment', 'subtotal', 'discount_percent', 'discount', 'delivery_fee', 'total', 'note', 'delivery', 'latitude', 'longitude', 'distance_km'])
            + ['progress' => $this->progress(), 'invoice' => $this->invoice(), 'items' => $this->items->map->only(['product_name', 'unit_price', 'quantity', 'free_quantity', 'line_total'])];
    }
}
