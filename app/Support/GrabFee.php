<?php

namespace App\Support;

/**
 * What delivery by Grab costs, from the shop to a pin on the map. Grab has no public price list for deliveries,
 * so this follows the published GrabBike fare: a base, a price per km and a minimum, all in riel.
 * resources/js/grab.js shows customers the same sum before they order.
 */
class GrabFee
{
    /** Roads are longer than the straight line between two places. */
    private const ROAD = 1.3;

    /** Further away, the order goes by bus or courier. */
    public const MAX_KM = 25;

    /** Null while the shop has not marked its own place on the map. */
    public static function quote(array $settings, float $latitude, float $longitude): ?array
    {
        if ($settings['shop_lat'] === '' || $settings['shop_lng'] === '') {
            return null;
        }

        $km = round(self::straight((float) $settings['shop_lat'], (float) $settings['shop_lng'], $latitude, $longitude) * self::ROAD, 1);
        $riel = max((int) $settings['grab_min'], round((int) $settings['grab_base'] + (int) $settings['grab_per_km'] * $km));
        $riel = (int) ceil($riel / 100) * 100;

        return ['km' => $km, 'riel' => $riel, 'usd' => round($riel / max(1, (int) $settings['exchange_rate']), 2)];
    }

    private static function straight(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * 6371 * asin(min(1, sqrt($a)));
    }
}
