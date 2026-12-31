<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|in:paid,unpaid,cancelled',
            'customer' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);

        return response()->json(
            Sale::query()->with('customer:id,name,phone')->withSum('items as items_count', 'quantity')->withCasts(['items_count' => 'integer'])
                ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($data['customer'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
                ->when($data['from'] ?? null, fn ($q, $d) => $q->where('sold_at', '>=', $d.' 00:00:00'))
                ->when($data['to'] ?? null, fn ($q, $d) => $q->where('sold_at', '<=', $d.' 23:59:59'))
                ->when($data['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                    ->where('invoice_no', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn ($q) => $q
                        ->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))))
                ->orderByDesc('sold_at')->orderByDesc('id')->paginate(24)
        );
    }

    public function show(Sale $sale): JsonResponse
    {
        return response()->json($sale->load(['items', 'customer', 'user:id,name']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => 'required|integer|between:1,100000',
            'items.*.unit_price' => 'required|numeric|between:0,9999999',
            'discount' => 'nullable|numeric|min:0',
            'customer_id' => 'nullable|integer|exists:customers,id', // chosen from the list
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:30',
            'channel' => ['required', Rule::in(Sale::CHANNELS)],
            // Cash on delivery is a promise, not money in hand, so it is only for unpaid sales.
            'payment_method' => ['required', Rule::in($request->input('status') === 'unpaid' ? [...Sale::PAYMENTS, 'cod'] : Sale::PAYMENTS)],
            'status' => 'required|in:paid,unpaid',
            'sold_on' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'note' => 'nullable|string|max:255',
            // Cash handed over at the POS; left out for sales typed in by hand.
            'received_usd' => 'nullable|numeric|between:0,9999999',
            'received_khr' => 'nullable|integer|between:0,99999999999',
            // Sent by the POS: sell even when the recorded stock has run out.
            'below_zero' => 'nullable|boolean',
        ]);

        $sale = DB::transaction(function () use ($data, $request) {
            // Lock in id order so two sales at once cannot deadlock or lose count.
            $products = Product::query()->whereIn('id', array_column($data['items'], 'product_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $lines = array_map(function (array $item) use ($products) {
                $product = $products[$item['product_id']];
                $price = round((float) $item['unit_price'], 2);

                return [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $price,
                    'unit_cost' => $product->cost,
                    'quantity' => (int) $item['quantity'],
                    'line_total' => round($price * $item['quantity'], 2),
                ];
            }, $data['items']);

            $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
            $discount = round((float) ($data['discount'] ?? 0), 2);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages(['discount' => 'បញ្ចុះតម្លៃមិនអាចលើសតម្លៃសរុបទេ']);
            }

            $total = round($subtotal - $discount, 2);
            $cash = $this->cashReceived($data, $total);

            $sale = Sale::create($cash + [
                'customer_id' => $this->customer($data)?->id,
                'user_id' => $request->user()->id,
                'channel' => $data['channel'],
                'payment_method' => $data['payment_method'],
                'status' => $data['status'],
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'cost_total' => round(array_sum(array_map(fn ($l) => $l['unit_cost'] * $l['quantity'], $lines)), 2),
                'note' => $data['note'] ?? null,
                'sold_at' => empty($data['sold_on']) ? now() : Carbon::parse($data['sold_on'])->setTimeFrom(now()),
            ]);
            $sale->update(['invoice_no' => sprintf('INV-%05d', $sale->id)]);
            $sale->items()->createMany($lines);

            foreach ($lines as $line) {
                $products[$line['product_id']]->moveStock(-$line['quantity'], 'sale', $sale->invoice_no, (bool) ($data['below_zero'] ?? false));
            }

            return $sale;
        });

        return response()->json($sale->load(['items', 'customer']), 201);
    }

    public function pay(Request $request, Sale $sale): JsonResponse
    {
        $data = $request->validate(['payment_method' => ['required', Rule::in(Sale::PAYMENTS)]]);

        DB::transaction(function () use ($sale, $data) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            abort_if($locked->status !== 'unpaid', 422, 'វិក្កយបត្រនេះមិនមែនជាប្រភេទមិនទាន់បង់ទេ');
            $locked->update(['status' => 'paid', 'payment_method' => $data['payment_method']]);
        });

        return $this->show($sale->fresh());
    }

    /** Fix a wrong choice (for example ABA instead of ACLEDA) on a sale already paid. */
    public function changePaymentMethod(Request $request, Sale $sale): JsonResponse
    {
        $data = $request->validate(['payment_method' => ['required', Rule::in(Sale::PAYMENTS)]]);

        DB::transaction(function () use ($sale, $data) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            abort_if($locked->status !== 'paid', 422, 'កែបានតែវិក្កយបត្រដែលបង់រួចប៉ុណ្ណោះ');

            if ($locked->payment_method !== $data['payment_method']) {
                // The cash handed over and the change belong to the old method.
                $locked->update($data + ['received_usd' => null, 'received_khr' => null, 'exchange_rate' => null]);
            }
        });

        return $this->show($sale->fresh());
    }

    /** Cancel keeps the invoice on record and puts the goods back in stock. */
    public function cancel(Sale $sale): JsonResponse
    {
        DB::transaction(function () use ($sale) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            abort_if($locked->status === 'cancelled', 422, 'វិក្កយបត្រនេះបានបោះបង់រួចហើយ');

            $items = $locked->items()->whereNotNull('product_id')->orderBy('product_id')->get();
            foreach ($items as $item) {
                Product::query()->lockForUpdate()->find($item->product_id)
                    ?->moveStock($item->quantity, 'cancel', $locked->invoice_no);
            }
            $locked->update(['status' => 'cancelled']);
        });

        return $this->show($sale->fresh());
    }

    /** Check the cash covers the total. Returns the columns to store, or nothing. */
    private function cashReceived(array $data, float $total): array
    {
        $usd = $data['received_usd'] ?? null;
        $khr = $data['received_khr'] ?? null;
        if (($usd === null && $khr === null) || $data['status'] !== 'paid' || $data['payment_method'] !== 'cash') {
            return [];
        }

        $rate = (int) Setting::values()['exchange_rate'];
        // Riel is rounded to 100 at the till, so up to 50 riel short is still paid in full.
        if ((float) $usd * $rate + (int) $khr < $total * $rate - 50.01) {
            throw ValidationException::withMessages(['received_usd' => 'ប្រាក់ទទួលមិនគ្រប់ចំនួនទេ']);
        }

        return ['received_usd' => (float) $usd, 'received_khr' => (int) $khr, 'exchange_rate' => $rate];
    }

    private function customer(array $data): ?Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::find($data['customer_id']);
        }

        $name = trim($data['customer_name'] ?? '');
        $phone = trim($data['customer_phone'] ?? '');

        if ($phone !== '') {
            return Customer::firstOrCreate(['phone' => $phone], ['name' => $name ?: $phone]);
        }

        return $name === '' ? null : Customer::create(['name' => $name]);
    }
}
