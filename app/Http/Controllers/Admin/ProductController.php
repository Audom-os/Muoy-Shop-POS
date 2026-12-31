<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Photo;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private const MAX_COLOURS = 20; // added at once

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:100',
            'sku' => 'nullable|string|max:50',
            'category' => 'nullable|integer',
            'stock' => 'nullable|in:low,out',
            'promotion' => 'nullable|integer',
            'first' => 'nullable|in:stocked', // the till: what can be handed over now
            'grouped' => 'nullable|boolean', // the colours of an item as one row
            'per_page' => 'nullable|integer|between:1,50',
        ]);

        $matching = Product::query()
            ->search($data['search'] ?? null)
            ->when($data['sku'] ?? null, fn ($q, $sku) => $q->whereRaw('LOWER(sku) = ?', [mb_strtolower($sku)]))
            ->when($data['category'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when(($data['stock'] ?? null) === 'low', fn ($q) => $q->whereColumn('stock', '<=', 'low_stock'))
            ->when(($data['stock'] ?? null) === 'out', fn ($q) => $q->where('stock', '<=', 0))
            ->when($data['promotion'] ?? null, fn ($q, $id) => $q->where('promotion_id', $id));
        $grouped = $request->boolean('grouped');
        $page = ($grouped ? Product::onePerGroup($matching, hidden: true) : $matching)
            // The colour in front has stock when any that matches has.
            ->when($data['first'] ?? null, fn ($q) => $q->orderByRaw('CASE WHEN products.stock > 0 THEN 0 ELSE 1 END'))
            ->orderByDesc($grouped ? 'newest_id' : 'id')
            ->with(['category:id,name,icon', 'promotion'])->paginate($data['per_page'] ?? 15)
            ->through(fn (Product $p) => $p->setAttribute('selling_price', $p->sellingPrice()));

        return response()->json($grouped ? $this->withColours($page) : $page);
    }

    /** Gives every item on the page its title and all its colours, also those the filters leave out. */
    private function withColours(LengthAwarePaginator $page): LengthAwarePaginator
    {
        $families = Product::query()->with('promotion')->whereIn('group_id', $page->pluck('group_id')->filter()->all())->orderByDesc('id')
            ->get(['id', 'group_id', 'name', 'variant', 'sku', 'stock', 'low_stock', 'cost', 'price', 'sale_price', 'promotion_id', 'images', 'is_visible'])
            ->each(fn (Product $p) => $p->setAttribute('selling_price', $p->sellingPrice())->unsetRelation('promotion'))->groupBy('group_id');

        return $page->through(fn (Product $p) => $p->setAttribute('title', $p->title())->setRelation('colours', $families[$p->group_id] ?? collect()));
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json($product->load('category:id,name,icon')->toArray() + [
            'title' => $product->title(),
            'colours' => $product->colours()->get(['id', 'name', 'variant', 'sku', 'stock', 'images']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $extra = $request->validate([
            'stock' => 'nullable|integer|between:0,1000000',
            'colour_of' => 'nullable|integer|exists:products,id',
            // More colours of the same item, made together with it.
            'colours' => 'nullable|array|max:'.self::MAX_COLOURS,
            'colours.*.variant' => ['required', 'string', 'max:100', 'distinct:ignore_case', Rule::notIn([$data['variant']])],
            'colours.*.sku' => ['nullable', 'string', 'max:50', 'distinct:ignore_case', Rule::notIn(array_filter([$data['sku'] ?? null])), Rule::unique('products', 'sku')],
            'colours.*.stock' => 'nullable|integer|between:0,1000000',
            // Left empty, a colour costs the same as the first one.
            'colours.*.cost' => $request->user()->allows('cost') ? 'nullable|numeric|between:0,9999999' : 'exclude',
            'colours.*.price' => 'nullable|numeric|between:0,9999999',
            'colours.*.sale_price' => ['nullable', 'numeric', 'min:0', function (string $field, mixed $value, Closure $fail) use ($request, $data) {
                if ((float) $value >= (float) ($request->input(substr($field, 0, -strlen('sale_price')).'price') ?? $data['price'])) {
                    $fail('តម្លៃបញ្ចុះត្រូវតិចជាងតម្លៃលក់');
                }
            }],
            ...$this->imageRules('colours.*.images'),
        ], [
            'colours.*.variant.required' => 'សូមបំពេញពណ៌',
            'colours.*.variant.*' => 'ពណ៌នេះមានពីរដង',
            'colours.*.sku.*' => 'កូដនេះមានរួចហើយ',
        ]);

        $product = DB::transaction(function () use ($request, $data, $extra) {
            $family = ($extra['colour_of'] ?? null) ? Product::query()->lockForUpdate()->findOrFail($extra['colour_of']) : null;
            $cost = $data['cost'] ?? $family?->cost;
            // Colours are listed newest first, so the last one of the form is made first.
            $colours = array_map(fn (array $colour) => [
                'variant' => $colour['variant'],
                'name' => Product::fullName($request->string('name')->toString(), $colour['variant']),
                'sku' => $colour['sku'] ?? null,
                'images' => $colour['images'] ?? [],
                'stock' => $colour['stock'] ?? 0,
                'cost' => $colour['cost'] ?? null,
                'price' => $colour['price'] ?? $data['price'],
                // The first colour's sale price belongs to the first colour's price.
                'sale_price' => $colour['sale_price'] ?? (isset($colour['price']) ? null : $data['sale_price'] ?? null),
            ], array_reverse($extra['colours'] ?? []));

            foreach ([...$colours, ['stock' => $extra['stock'] ?? 0]] as $row) {
                $product = new Product($row + $data);
                $product->cost = $row['cost'] ?? $cost ?? 0;
                if ($family) {
                    $product->joinGroupOf($family);
                }
                $product->save();
                if ($product->sku === null) {
                    $product->update(['sku' => $this->freeSku($product->id)]);
                }
                if ($row['stock'] > 0 && $request->user()->allows('stock')) {
                    $product->moveStock((int) $row['stock'], 'in', 'ស្តុកដំបូង');
                }
                $family = $product;
            }
            $this->shareTitle($product);

            return $product;
        });

        return response()->json($product, 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $old = $product->images ?? [];
        $data = $this->validated($request, $product);
        $data['sku'] ??= $product->sku;
        DB::transaction(function () use ($product, $data) {
            $product->update($data);
            $this->shareTitle($product);
        });
        $this->deleteImages(array_diff($old, $product->images ?? []));

        return response()->json($product);
    }

    /** Puts an item on a promotion or takes it off, straight from the list. It counts for all colours of the item. */
    public function promote(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate(['promotion_id' => 'present|nullable|integer|exists:promotions,id']);
        DB::transaction(function () use ($product, $data) {
            $product->update($data);
            $this->shareTitle($product);
        });

        return response()->json($product->load('promotion')->setAttribute('selling_price', $product->sellingPrice()));
    }

    public function destroy(Product $product): Response
    {
        $images = $product->images ?? [];
        $product->delete();
        $this->deleteImages($images);

        return response()->noContent();
    }

    /** Stock in (adds) or a recount (sets the real number on the shelf). */
    public function stock(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:in,adjust',
            'quantity' => ['required', 'integer', 'max:1000000', $request->input('type') === 'in' ? 'min:1' : 'min:0'],
            'note' => 'nullable|string|max:255',
        ]);

        $product = DB::transaction(function () use ($product, $data) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $change = $data['type'] === 'in' ? $data['quantity'] : $data['quantity'] - $product->stock;
            if ($change !== 0) {
                $product->moveStock($change, $data['type'], $data['note'] ?? null);
            }

            return $product;
        });

        return response()->json($product);
    }

    public function movements(Request $request): JsonResponse
    {
        $data = $request->validate(['product' => 'nullable|integer', 'type' => 'nullable|in:in,adjust,sale,cancel']);

        return response()->json(
            StockMovement::query()->with(['product:id,name,sku', 'user:id,name'])
                ->when($data['product'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
                ->when($data['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                ->latest('id')->paginate(24)
        );
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:6144']);
        $path = $request->file('image')->store('products', 'uploads');
        Photo::makeThumb($path);

        return response()->json(['path' => "/uploads/{$path}"], 201);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $seesCost = $request->user()->allows('cost');
        $data = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:150', // without the colour
            // A form opened before colours existed sends the full name and no colour: refuse it.
            'variant' => [$product?->variant ? 'present' : 'nullable', 'nullable', 'string', 'max:100', Rule::requiredIf(fn () => $request->filled('colour_of') || $request->input('colours'))],
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('products')->ignore($product)],
            'description' => 'nullable|string|max:5000',
            'cost' => $seesCost ? 'required|numeric|between:0,9999999' : 'exclude', // cannot change what they cannot see
            'price' => 'required|numeric|between:0,9999999',
            'sale_price' => 'nullable|numeric|min:0|lt:price',
            'low_stock' => 'required|integer|between:0,100000',
            ...$this->imageRules('images'),
            'is_visible' => 'required|boolean',
            'is_featured' => 'required|boolean',
            'promotion_id' => 'sometimes|nullable|integer|exists:promotions,id',
        ], ['variant.present' => 'ទំព័រនេះចាស់ហើយ សូម Refresh រួចកែម្ដងទៀត']);
        $data['variant'] ??= null;
        $data['name'] = Product::fullName($data['name'], $data['variant']);

        return $data;
    }

    private function imageRules(string $field): array
    {
        return [
            $field => 'nullable|array|max:6',
            "{$field}.*" => ['string', 'regex:#^/uploads/products/[A-Za-z0-9]+\.(jpg|jpeg|png|webp)$#'],
        ];
    }

    /** All colours of one item keep the same title, category and promotion. */
    private function shareTitle(Product $product): void
    {
        foreach ($product->colours()->whereKeyNot($product->id)->get() as $colour) {
            $colour->update(['name' => Product::fullName($product->title(), $colour->variant), 'category_id' => $product->category_id, 'promotion_id' => $product->promotion_id]);
        }
    }

    private function freeSku(int $id): string
    {
        $sku = sprintf('MS%04d', $id);

        return Product::where('sku', $sku)->exists() ? $sku.'-'.strtoupper(bin2hex(random_bytes(2))) : $sku;
    }

    private function deleteImages(array $paths): void
    {
        foreach ($paths as $path) {
            if (! Product::whereJsonContains('images', $path)->exists()) {
                $file = substr($path, strlen('/uploads/'));
                Storage::disk('uploads')->delete([$file, Photo::thumb($file)]);
            }
        }
    }
}
