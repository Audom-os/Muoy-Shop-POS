<?php

namespace App\Models;

use App\Support\BankGroup;
use App\Support\Khqr;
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
        // The text inside the shop's KHQR codes, at ABA and at ACLEDA. Orders sent in Telegram are answered with the first, amount included.
        'shop_khqr' => '',
        'shop_khqr_acleda' => '',
        // Left empty, the website says that the shop will tell the customer.
        'delivery_siem_reap' => '',
        // The couriers to other provinces, see Order::COURIERS.
        'delivery_jt' => '2',
        'delivery_vireak' => '3',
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

    /** Every setting but the texts in KHQR is public: the website shows them. Keep secrets in .env. */
    public static function values(): array
    {
        $stored = static::query()->pluck('value', 'key')->map(fn ($v) => $v ?? '')->all();

        return array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
    }

    /** Whether customers can pay an order on the website: there is a code, and ABA's messages say what was paid. */
    public static function payOnline(): bool
    {
        return static::values()[Khqr::BANKS['aba']] !== '' && BankGroup::ready();
    }

    /** What a browser gets: the account numbers in the KHQR texts stay here, it only learns whether there is a code. */
    public static function shown(): array
    {
        $values = static::values();
        foreach (Khqr::BANKS as $key) {
            $values[$key] = $values[$key] === '' ? '' : '1';
        }

        return $values + ['pay_online' => self::payOnline()];
    }
}
