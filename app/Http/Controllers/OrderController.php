<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Numbering;
use App\Support\TelegramBot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The cart and checkout of the customer website. No sign-in, so nothing the browser says about prices is trusted. */
class OrderController extends Controller
{
    private const MAX_LINES = 40;

    private const MAX_QUANTITY = 50;

    /** Fresh names, prices and stock state for the products in a cart. */
    public function cart(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'regex:/^\d{1,10}(,\d{1,10}){0,'.(self::MAX_LINES - 1).'}$/']]);

        return response()->json(
            Product::query()->with('category')->where('is_visible', true)->findMany(explode(',', $data['ids']))->map->toPublicArray()
        );
    }

    public function store(Request $request, TelegramBot $bot): JsonResponse
    {
        $settings = Setting::values();
        $data = $request->validate([
            'request_key' => 'required|uuid',
            'name' => 'required|string|max:100',
            'phone' => ['required', 'string', 'regex:/^\+?\d[\d \-]{7,18}$/'],
            'area' => ['required', Rule::in(Order::AREAS)],
            'address' => 'required|string|max:255',
            'payment' => [Rule::requiredIf($settings['pay_on_website'] === '1'), Rule::in(Order::PAYMENTS)],
            'note' => 'nullable|string|max:255',
            'subtotal' => 'required|numeric', // what the customer saw
            'items' => 'required|array|min:1|max:'.self::MAX_LINES,
            'items.*.product_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|between:1,'.self::MAX_QUANTITY,
        ], [
            'name.required' => 'សូមបំពេញឈ្មោះ',
            'phone.*' => 'សូមបំពេញលេខទូរស័ព្ទឱ្យត្រឹមត្រូវ',
            'address.required' => 'សូមបំពេញអាសយដ្ឋានដឹកជញ្ជូន',
        ]);

        if ($sent = Order::query()->firstWhere('request_key', $data['request_key'])) {
            return response()->json($sent->toPublicArray());
        }

        $lines = $this->lines($data['items']);
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        if (abs($subtotal - (float) $data['subtotal']) > 0.004) {
            throw ValidationException::withMessages(['items' => 'តម្លៃទំនិញទើបប្ដូរ។ សូមពិនិត្យតម្លៃថ្មី រួចបញ្ជាទិញម្ដងទៀត។']);
        }

        if ($settings['pay_on_website'] !== '1') {
            $data['payment'] = 'telegram';
        }
        $fee = $settings["delivery_{$data['area']}"];
        $fee = $fee === '' ? null : (float) $fee;

        try {
            $order = DB::transaction(function () use ($data, $lines, $subtotal, $fee) {
                $order = Order::create([
                    'order_no' => Numbering::next('ORD', 'orders', 'order_no'),
                    ...collect($data)->only(['request_key', 'name', 'area', 'address', 'payment', 'note']),
                    'phone' => preg_replace('/[ \-]/', '', $data['phone']),
                    'subtotal' => $subtotal,
                    'delivery_fee' => $fee,
                    'total' => round($subtotal + (float) $fee, 2),
                ]);
                $order->items()->createMany($lines);

                return $order;
            });
        } catch (UniqueConstraintViolationException) {
            // Two taps at the same moment: both get the one order.
            return response()->json(Order::query()->where('request_key', $data['request_key'])->firstOrFail()->toPublicArray());
        }
        $bot->announce($order);

        return response()->json($order->toPublicArray(), 201);
    }

    /** Lets the customer's page follow what the shop does with the order. */
    public function show(string $key): JsonResponse
    {
        return response()->json(Order::query()->with(['items', 'sale'])->where('request_key', $key)->firstOrFail()->toPublicArray());
    }

    /** Priced from the shop list. Refuses what cannot be bought, without telling how many are left. */
    private function lines(array $items): array
    {
        $products = Product::query()->where('is_visible', true)->findMany(array_column($items, 'product_id'))->keyBy('id');

        return array_map(function (array $item) use ($products) {
            $product = $products->get($item['product_id']);
            $problem = match (true) {
                $product === null => 'ទំនិញមួយក្នុងកន្ត្រកលែងលក់ហើយ',
                $product->stock < 1 => "«{$product->name}» អស់ស្តុកហើយ",
                $product->stock < $item['quantity'] => "«{$product->name}» នៅសល់មិនគ្រប់ចំនួនទេ។ សូមបន្ថយចំនួន។",
                default => null,
            };
            if ($problem) {
                throw ValidationException::withMessages(['items' => $problem]);
            }

            return [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => $product->sellingPrice(),
                'quantity' => (int) $item['quantity'],
                'line_total' => round($product->sellingPrice() * $item['quantity'], 2),
            ];
        }, $items);
    }
}
