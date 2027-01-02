<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/**
 * Serves the Vue app. The meta tags are filled in on the server so links
 * shared on Facebook or Telegram show the right name and photo.
 */
class SpaController extends Controller
{
    public function index(): View
    {
        $shop = Setting::values();

        return $this->page($shop['shop_name'], "{$shop['shop_name']} · {$shop['tagline']}");
    }

    /** By its number, because «web», which would look it up, is not on this route. */
    public function product(int $product): View
    {
        $product = Product::query()->where('is_visible', true)->findOrFail($product);
        $shop = Setting::values();

        return $this->page(
            "{$product->name} · {$shop['shop_name']}",
            '$'.number_format($product->sellingPrice(), 2).' '.Str::limit((string) $product->description, 140),
            $product->images[0] ?? null,
        );
    }

    private function page(string $title, string $description, ?string $image = null): View
    {
        return view('app', [
            'title' => $title,
            'description' => trim($description),
            'image' => url($image ?? '/images/logo-share.png'),
        ]);
    }
}
