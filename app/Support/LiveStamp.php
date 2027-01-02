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

    /** What is new about the website orders: one more, one changed, or one that somebody has seen. */
    public static function orders(): string
    {
        return self::hash(DB::table('orders')->selectRaw('count(*) as number, max(updated_at) as changed, sum(case when seen_at is null then 1 else 0 end) as unseen')->first());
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

        return self::hash([$query->first(), Setting::values()]);
    }

    /** With a key, so that nobody can work the stock or the sales out of it. */
    private static function hash(mixed $facts): string
    {
        return substr(hash_hmac('sha256', json_encode($facts), config('app.key')), 0, 16);
    }
}
