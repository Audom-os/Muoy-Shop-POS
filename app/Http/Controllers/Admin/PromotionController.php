<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Promotion::query()->withCount('products')->latest('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(Promotion::create($this->validated($request)), 201);
    }

    public function update(Request $request, Promotion $promotion): JsonResponse
    {
        $promotion->update($this->validated($request, $promotion));

        return response()->json($promotion);
    }

    /** The items stay, without the promotion. */
    public function destroy(Promotion $promotion): Response
    {
        $promotion->delete();

        return response()->noContent();
    }

    /** How many items of each category are on this promotion, and how many on another one. */
    public function categories(Promotion $promotion): JsonResponse
    {
        return response()->json(Category::query()->has('products')->orderBy('sort_order')->orderBy('id')->withCount([
            'products as total',
            'products as on' => fn ($q) => $q->where('promotion_id', $promotion->id),
            'products as elsewhere' => fn ($q) => $q->whereNotNull('promotion_id')->where('promotion_id', '!=', $promotion->id),
        ])->get(['id', 'name']));
    }

    /** Many items at once: a category, or without one the whole shop. Items on another promotion keep it, unless replace is asked for. */
    public function products(Request $request, Promotion $promotion): JsonResponse
    {
        $data = $request->validate(['category_id' => 'nullable|integer|exists:categories,id', 'on' => 'required|boolean', 'replace' => 'boolean']);
        $changed = Product::query()->when($data['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($data['on'] && ($data['replace'] ?? false),
                fn ($q) => $q->where(fn ($q) => $q->whereNull('promotion_id')->orWhere('promotion_id', '!=', $promotion->id)),
                fn ($q) => $q->where('promotion_id', $data['on'] ? null : $promotion->id))
            ->update(['promotion_id' => $data['on'] ? $promotion->id : null]);

        return response()->json(['changed' => $changed]);
    }

    /** No item of this category is on any promotion any more. */
    public function clear(Category $category): JsonResponse
    {
        return response()->json(['changed' => $category->products()->whereNotNull('promotion_id')->update(['promotion_id' => null])]);
    }

    private function validated(Request $request, ?Promotion $promotion = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('promotions')->ignore($promotion)],
            'type' => 'required|in:free,percent',
            'buy' => 'nullable|required_if:type,free|integer|between:1,100',
            'free' => 'nullable|required_if:type,free|integer|between:1,100',
            'percent_off' => 'nullable|required_if:type,percent|numeric|between:1,99',
            'is_active' => 'required|boolean',
        ], ['name.unique' => 'មាន Promotion ឈ្មោះនេះរួចហើយ']);

        return ['name' => $data['name'], 'is_active' => $data['is_active']] + ($data['type'] === 'free'
            ? ['buy' => $data['buy'], 'free' => $data['free'], 'percent_off' => null]
            : ['buy' => null, 'free' => null, 'percent_off' => $data['percent_off']]);
    }
}
