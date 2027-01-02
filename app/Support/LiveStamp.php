<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/** Short texts that change whenever something new is worth showing. Open pages compare them (resources/js/live.js). */
class LiveStamp
{
    /** The version of the website itself. It changes when new JavaScript or CSS is online. */
    public static function app(): string
    {
        $built = public_path('build/manifest.json');

        return is_file($built) && ! is_file(public_path('hot')) ? substr(md5_file($built), 0, 12) : 'dev';
    }

    /** What customers see: products, categories and settings. */
    public static function shop(): string
    {
        return self::of(['products', 'categories', 'promotions']);
    }

    /** What the admin pages list. */
    public static function admin(): string
    {
        return self::of(['products', 'categories', 'orders', 'sales', 'customers', 'promotions', 'expenses']);
    }

    private static function of(array $tables): string
    {
        $query = DB::query();
        foreach ($tables as $table) {
            $query->selectSub(DB::table($table)->selectRaw('count(*)'), "{$table}_count")
                ->selectSub(DB::table($table)->selectRaw('max(updated_at)'), "{$table}_changed");
        }
        // Several sales can happen within the second that updated_at counts in.
        $query->selectSub(DB::table('products')->selectRaw('sum(stock)'), 'stock');

        // With a key, so that nobody can work the stock out of it.
        return substr(hash_hmac('sha256', json_encode([$query->first(), Setting::values()]), config('app.key')), 0, 16);
    }
}
