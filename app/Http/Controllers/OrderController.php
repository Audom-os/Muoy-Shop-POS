<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\KhqrController;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Support\FreePieces;
use App\Support\GrabFee;
use App\Support\Khqr;
use App\Support\Numbering;
use App\Support\TelegramBot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
            Product::query()->with(['category', 'promotion'])->where('is_visible', true)->findMany(explode(',', $data['ids']))->map->toPublicArray()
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
            // In town a pin on the map says enough, and without either the customer comes to the shop. A courier to another province needs the address in words.
            'address' => ['nullable', Rule::requiredIf($request->input('area') !== 'siem_reap'), 'string', 'max:255'],
            'delivery' => ['nullable', Rule::in(['grab', ...array_keys(Order::COURIERS)])],
            'latitude' => 'nullable|required_if:delivery,grab|required_with:longitude|numeric|between:9,15', // Cambodia
            'longitude' => 'nullable|required_with:latitude|numeric|between:102,108',
            'delivery_fee' => 'nullable|numeric', // what the customer saw
            'discount' => 'nullable|numeric', // what the customer saw
            'note' => 'nullable|string|max:255',
            'subtotal' => 'required|numeric', // what the customer saw
            'items' => 'required|array|min:1|max:'.self::MAX_LINES,
            'items.*.product_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|between:1,'.self::MAX_QUANTITY,
        ], [
            'name.required' => 'សូមបំពេញឈ្មោះ',
            'phone.*' => 'សូមបំពេញលេខទូរស័ព្ទឱ្យត្រឹមត្រូវ',
            'address.required' => 'សូមបំពេញអាសយដ្ឋានដឹកជញ្ជូន',
            'latitude.*' => 'សូមជ្រើសទីតាំងទទួលទំនិញលើផែនទី',
            'longitude.*' => 'សូមជ្រើសទីតាំងទទួលទំនិញលើផែនទី',
        ]);

        if ($sent = Order::query()->firstWhere('request_key', $data['request_key'])) {
            return response()->json($sent->toPublicArray());
        }

        [$lines, $promoted] = $this->lines($data['items']);
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        if (abs($subtotal - (float) $data['subtotal']) > 0.004) {
            throw ValidationException::withMessages(['items' => 'តម្លៃទំនិញទើបប្ដូរ។ សូមពិនិត្យតម្លៃថ្មី រួចបញ្ជាទិញម្ដងទៀត។']);
        }

        $delivery = $this->delivery($data, $settings);
        $percent = Customer::withDiscount($data['name'], $data['phone'])->discount ?? 0;
        // Items on a promotion are not discounted a second time.
        $discount = round(array_sum(array_column(array_filter($lines, fn ($line) => ! $promoted[$line['product_id']]), 'line_total')) * $percent / 100, 2);
        if ($discount < (float) ($data['discount'] ?? 0) - 0.02) {
            throw ValidationException::withMessages(['discount' => 'ការបញ្ចុះតម្លៃទើបប្ដូរ។ សូមពិនិត្យតម្លៃថ្មី រួចបញ្ជាទិញម្ដងទៀត។']);
        }

        try {
            $order = DB::transaction(function () use ($data, $lines, $subtotal, $delivery, $percent, $discount) {
                $order = Order::create([
                    'order_no' => Numbering::next('ORD', 'orders', 'order_no'),
                    ...collect($data)->only(['request_key', 'name', 'area', 'note']),
                    'payment' => Setting::payOnline() ? 'khqr' : 'telegram', // the code on the website, or agreed with the shop in the chat
                    ...$delivery,
                    'address' => $data['address'] ?? (isset($data['latitude']) ? Order::ON_THE_MAP : Order::AT_THE_SHOP),
                    'phone' => preg_replace('/[ \-]/', '', $data['phone']),
                    'subtotal' => $subtotal,
                    'discount_percent' => $percent,
                    'discount' => $discount,
                    'total' => round($subtotal - $discount + (float) $delivery['delivery_fee'], 2),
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

    /** The percent off for a customer whom the shop gave one. Says nothing else about who is a customer. */
    public function discount(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'phone' => 'required|string|max:30']);

        return response()->json(['percent' => Customer::withDiscount($data['name'], $data['phone'])->discount ?? 0]);
    }

    /** Lets the customer's page follow what the shop does with the order. */
    public function show(string $key): JsonResponse
    {
        return response()->json(Order::query()->with(['items', 'sale.items'])->where('request_key', $key)->firstOrFail()->toPublicArray());
    }

    /** The KHQR card with the amount, for the customer who placed the order. ABA's message then settles it (BankGroup). */
    public function khqr(Request $request, string $key): Response
    {
        $data = $request->validate(['currency' => KhqrController::CHOICE['currency']]);
        $order = Order::query()->where('request_key', $key)->firstOrFail();
        abort_unless($order->status === 'new' && Setting::payOnline(), 404);

        $card = KhqrController::card(Khqr::forOrder($order, 'aba', $data['currency'] ?? Khqr::RIEL, Order::PAY_MINUTES));
        // Not a change of the order: the lists of the shop need not look again.
        Order::query()->whereKey($order->id)->toBase()->update(['khqr_shown_at' => now()]);

        return $card;
    }

    /** Where the order goes and what that costs. A fee of null means that the shop tells the customer. */
    private function delivery(array $data, array $settings): array
    {
        $price = fn (string $key) => $settings["delivery_{$key}"] === '' ? null : (float) $settings["delivery_{$key}"];
        if ($data['area'] === 'province') {
            $courier = $data['delivery'] ?? null;
            // None, from a page left open since before there was a choice: the shop asks.
            if (! isset(Order::COURIERS[$courier])) {
                return ['delivery_fee' => null];
            }
            $this->refuseChangedFee($price($courier), $data);

            return ['delivery' => $courier, 'delivery_fee' => $price($courier)];
        }

        $atShop = ! isset($data['address']) && ! isset($data['latitude']);
        $plain = ['delivery_fee' => $atShop ? 0 : $price('siem_reap')];
        if (! isset($data['latitude'])) {
            return $plain;
        }

        $place = ['latitude' => round((float) $data['latitude'], 6), 'longitude' => round((float) $data['longitude'], 6)];
        if (($data['delivery'] ?? null) !== 'grab') {
            return $plain + $place;
        }

        $quote = GrabFee::quote($settings, ...array_values($place));
        if ($quote && $quote['km'] > GrabFee::MAX_KM) {
            throw ValidationException::withMessages(['latitude' => 'ទីតាំងនេះឆ្ងាយពេកសម្រាប់ Grab។ សូមជ្រើស «តាមខេត្ត»។']);
        }
        $this->refuseChangedFee($quote['usd'] ?? null, $data);

        return ['delivery' => 'grab', 'delivery_fee' => $quote['usd'] ?? null, 'distance_km' => $quote['km'] ?? null] + $place;
    }

    /** A few cents apart is rounding. More means that the shop changed its price while the customer was ordering. */
    private function refuseChangedFee(?float $fee, array $data): void
    {
        if ($fee !== null && abs($fee - (float) ($data['delivery_fee'] ?? 0)) > 0.05) {
            throw ValidationException::withMessages(['delivery_fee' => 'ថ្លៃដឹកទើបប្ដូរ។ សូមពិនិត្យតម្លៃថ្មី រួចបញ្ជាទិញម្ដងទៀត។']);
        }
    }

    /**
     * Priced from the shop list. Refuses what cannot be bought, without telling how many are left.
     *
     * @return array{array<int, array>, array<int, bool>} the lines, and by product id whether it is on a promotion
     */
    private function lines(array $items): array
    {
        $products = Product::query()->with('promotion')->where('is_visible', true)->findMany(array_column($items, 'product_id'))->keyBy('id');

        $promoted = $products->map(fn (Product $product) => $product->promo() !== null)->all();
        $counted = collect($items)->pluck('quantity', 'product_id')->filter(fn ($quantity, $id) => $products->get($id)?->promo()?->free);
        $free = FreePieces::count($counted->map(fn ($quantity, $id) => [
            'group' => $products[$id]->promotion_id.'|'.$products[$id]->category_id, 'price' => $products[$id]->sellingPrice(), 'quantity' => (int) $quantity,
            'buy' => $products[$id]->promo()->buy, 'free' => $products[$id]->promo()->free,
        ])->all());

        $lines = array_map(function (array $item) use ($products, $free) {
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
                'free_quantity' => $free[$product->id] ?? 0,
                'line_total' => round($product->sellingPrice() * ($item['quantity'] - ($free[$product->id] ?? 0)), 2),
            ];
        }, $items);

        return [$lines, $promoted];
    }
}
