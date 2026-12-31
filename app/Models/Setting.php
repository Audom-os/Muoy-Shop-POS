<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const DEFAULTS = [
        'shop_name' => 'Muoy Shop',
        'tagline' => 'Fashion & accessories',
        'phone' => '092 235 446',
        'address' => '',
        'hours' => '',
        'telegram' => 'https://t.me/muoy_shop',
        'facebook' => 'https://facebook.com/muoyshop',
        'tiktok' => 'https://www.tiktok.com/@muoy_shop',
        'exchange_rate' => '4100',
        // The text inside the shop's KHQR code. Orders sent in Telegram are answered with it, amount included.
        'shop_khqr' => '',
        'khqr_currency' => '840', // the amount is in dollars; 116: in riel
        // Empty: customers order, then pay the shop in Telegram. 1: they choose how to pay in the cart.
        'pay_on_website' => '',
        // Where website customers pay. They type the amount themselves; empty turns it off.
        'payway_link' => 'https://link.payway.com.kh/2l614445b',
        'payway_methods' => 'abapay_khqr', // only what ABA approved: these logos are shown to customers
        // Left empty, the website says that the shop will tell the customer.
        'delivery_siem_reap' => '',
        'delivery_province' => '',
        'return_days' => '',
        // Where the shop is on the map. Grab fees are counted from here, in riel; without it the shop tells the fee.
        'shop_lat' => '',
        'shop_lng' => '',
        'grab_base' => '1500',
        'grab_per_km' => '1000',
        'grab_min' => '2500',
    ];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** Every setting is public: the website shows them. Keep secrets in .env. */
    public static function values(): array
    {
        $stored = static::query()->pluck('value', 'key')->map(fn ($v) => $v ?? '')->all();

        return array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
    }
}
