<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public, read-only API for the customer website. */
class ShopController extends Controller
{
    public function shop(): JsonResponse
    {
        return response()->json([
            'settings' => Setting::shown(),
            'categories' => Category::query()
                ->withCount(['products' => fn ($q) => $q->where('is_visible', true)])
                ->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'name', 'icon']),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:new,price_asc,price_desc',
            'featured' => 'nullable|boolean',
            'sale' => 'nullable|boolean',
            'per_page' => 'nullable|integer|between:1,48',
        ]);

        $matching = Product::query()->where('is_visible', true)
            ->search($data['search'] ?? null)
            ->when($data['category'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
            ->when($request->boolean('sale'), fn ($q) => $q->where(fn ($q) => $q->whereNotNull('sale_price')->orWhere(fn ($q) => $q->onPromotion())));

        $query = Product::onePerGroup($matching)->with(['category', 'promotion']);
        match ($data['sort'] ?? 'new') {
            'price_asc' => $query->orderBy('lowest'),
            'price_desc' => $query->orderByDesc('lowest'),
            default => $query,
        };

        return response()->json(
            $query->orderByDesc('newest_id')->paginate($data['per_page'] ?? 12)->through($this->card(...))
        );
    }

    /** By its number, because «web», which would look it up, is not on this route. */
    public function product(int $product): JsonResponse
    {
        $product = Product::query()->where('is_visible', true)->findOrFail($product);

        $colours = $product->colours()->with(['category', 'promotion'])->where('is_visible', true)->get();
        $related = Product::onePerGroup(
            Product::query()->where('is_visible', true)
                ->where('category_id', $product->category_id)
                ->whereKeyNot($colours->modelKeys())
        )->with(['category', 'promotion'])->orderByDesc('newest_id')->limit(4)->get();

        return response()->json([
            'product' => $product->load('category')->toPublicArray(),
            'options' => $colours->map->toPublicArray(),
            'related' => $related->map($this->card(...)),
        ]);
    }

    /** A product in a list, standing for all of its colours. */
    private function card(Product $product): array
    {
        return $product->toPublicArray() + [
            'options_count' => (int) $product->options_count,
            // Only when the colours do not all cost the same.
            'price_from' => (float) $product->lowest < (float) $product->highest ? (float) $product->lowest : null,
        ];
    }
}
