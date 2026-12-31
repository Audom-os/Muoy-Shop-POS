<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public const ICONS = ['necklace', 'bracelet', 'ring', 'earrings', 'watch', 'glasses', 'bag', 'hat', 'belt', 'clip', 'keychain', 'socks', 'cream', 'toy', 'other'];

    public function index(): JsonResponse
    {
        // Each category is shown with a photo of one of its products: a featured one, else the newest.
        $photos = Product::query()->select('images')->whereColumn('category_id', 'categories.id')
            ->where('is_visible', true)->whereJsonLength('images', '>', 0)
            ->orderByDesc('is_featured')->orderByDesc('id')->limit(1);

        return response()->json(
            Category::query()->addSelect(['photo' => $photos])->withCasts(['photo' => 'array'])->withCount('products')
                ->orderBy('sort_order')->orderBy('id')->get()
                ->each(fn (Category $c) => $c->photo = $c->photo[0] ?? null)
        );
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(Category::create($this->validated($request)), 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $category->update($this->validated($request, $category));

        return response()->json($category);
    }

    public function destroy(Category $category): Response
    {
        abort_if($category->products()->exists(), 422, 'ប្រភេទនេះមានទំនិញនៅឡើយ។ សូមប្ដូរទំនិញទៅប្រភេទផ្សេងជាមុនសិន។');
        $category->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories')->ignore($category)],
            'icon' => ['required', Rule::in(self::ICONS)],
            'sort_order' => 'required|integer|between:0,1000',
        ]);
    }
}
