<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Everything the POS needs to sell without Internet. Each device keeps a copy (resources/js/catalogue.js) and asks only for what is new. */
class CatalogueController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['since' => 'nullable|date_format:Y-m-d H:i:s', 'customers' => 'nullable|string|max:40']);
        // A minute earlier: something being saved right now may carry a time that is already over.
        $at = now()->subMinute()->format('Y-m-d H:i:s');
        $customers = Customer::query()->withSum(['sales as owed' => fn ($q) => $q->where('status', 'unpaid')], 'total')->latest('id')->get(['id', 'name', 'phone', 'discount'])
            ->map(fn (Customer $c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'discount' => $c->discount, 'owed' => (float) $c->owed]);
        $mark = md5($customers->toJson());

        return response()->json([
            'at' => $at,
            'products' => Product::query()->when($data['since'] ?? null, fn ($q, $since) => $q->where('updated_at', '>=', $since))
                ->get(['id', 'group_id', 'category_id', 'promotion_id', 'name', 'variant', 'sku', 'stock', 'low_stock', 'price', 'sale_price', 'images'])
                ->map(fn (Product $p) => ['image' => $p->images[0] ?? null] + $p->only('id', 'group_id', 'category_id', 'promotion_id', 'name', 'variant', 'sku', 'stock', 'low_stock', 'price', 'sale_price')),
            'count' => Product::query()->count(), // tells the device that something was deleted
            'categories' => Category::query()->get(['id', 'name', 'icon']),
            'promotions' => Promotion::query()->where('is_active', true)->get(['id', 'name', 'buy', 'free', 'percent_off', 'is_active']),
            'customers' => $mark === ($data['customers'] ?? null) ? null : $customers,
            'customers_mark' => $mark,
        ]);
    }
}
