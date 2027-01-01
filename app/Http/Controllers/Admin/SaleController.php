<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordSale;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
                    ->where('invoice_no', 'like', "%{$term}%")->orWhere('offline_no', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn ($q) => $q
                        ->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))))
                ->orderByDesc('sold_at')->orderByDesc('id')->paginate(24)
        );
    }

    public function show(Sale $sale): JsonResponse
    {
        return response()->json($sale->load(['items', 'customer', 'user:id,name', 'bankPayment']));
    }

    public function store(Request $request, RecordSale $record): JsonResponse
    {
        // The POS finished this sale by itself, perhaps hours ago without Internet. What was deleted since then must not stop it.
        $done = $request->filled('client_key');
        $data = $request->validate([
            'client_key' => 'nullable|uuid',
            'offline_no' => 'nullable|string|max:20',
            'ago' => 'nullable|integer|between:0,31536000', // seconds since the sale; the device's own clock may be wrong
            'exchange_rate' => 'nullable|integer|between:1,1000000', // the riel rate it was sold at
            'items' => 'required|array|min:1|max:500',
            'items.*.product_id' => ['required', 'integer', 'distinct', ...($done ? [] : ['exists:products,id'])],
            'items.*.name' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|integer|between:1,100000',
            'items.*.free_quantity' => 'nullable|integer|min:0', // a promotion that gives pieces for free
            'items.*.unit_price' => 'required|numeric|between:0,9999999',
            'items.*.discount' => 'nullable|numeric|min:0', // off this item alone
            'discount' => 'nullable|numeric|min:0', // off the sale, with what came off its items
            'customer_id' => ['nullable', 'integer', ...($done ? [] : ['exists:customers,id'])], // chosen from the list
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:30',
            'channel' => ['required', Rule::in(Sale::CHANNELS)],
            // Cash on delivery is a promise, not money in hand, so it is only for unpaid sales.
            'payment_method' => ['required', Rule::in($request->input('status') === 'unpaid' ? [...Sale::PAYMENTS, 'cod'] : Sale::PAYMENTS)],
            'status' => 'required|in:paid,unpaid',
            'in_riel' => 'sometimes|boolean',
            'bank_payment_id' => 'sometimes|integer', // the money the POS saw arrive at ABA
            'sold_on' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'note' => 'nullable|string|max:255',
            // Cash handed over at the POS; left out for sales typed in by hand.
            'received_usd' => 'nullable|numeric|between:0,9999999',
            'received_khr' => 'nullable|integer|between:0,99999999999',
            // Sent by the POS: sell even when the recorded stock has run out.
            'below_zero' => 'nullable|boolean',
        ]);

        // An answer that got lost on the way makes the POS send the same sale again.
        $known = fn () => $done ? Sale::query()->firstWhere('client_key', $data['client_key']) : null;
        try {
            $sale = $known() ?? $record($data, $request->user()->id);
        } catch (UniqueConstraintViolationException $e) {
            $sale = $known() ?? throw $e;
        }

        return response()->json($sale->load(['items', 'customer', 'bankPayment'])->toArray() + [
            'stocks' => Product::query()->whereKey($sale->items->pluck('product_id')->filter())->pluck('stock', 'id'), // what is left now
        ], 201);
    }

    public function pay(Request $request, Sale $sale): JsonResponse
    {
        $data = $request->validate(['payment_method' => ['required', Rule::in(Sale::PAYMENTS)], 'in_riel' => 'sometimes|boolean']);

        DB::transaction(function () use ($sale, $data) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            abort_if($locked->status !== 'unpaid', 422, 'វិក្កយបត្រនេះមិនមែនជាប្រភេទមិនទាន់បង់ទេ');
            $locked->update(['status' => 'paid', 'payment_method' => $data['payment_method']] + Sale::paidIn((bool) ($data['in_riel'] ?? false)));
        });

        return $this->show($sale->fresh());
    }

    /** Fix a wrong choice (for example cash instead of KHQR, or dollars instead of riel) on a sale already paid. */
    public function changePaymentMethod(Request $request, Sale $sale): JsonResponse
    {
        $data = $request->validate(['payment_method' => ['required', Rule::in(Sale::PAYMENTS)], 'in_riel' => 'sometimes|boolean']);

        DB::transaction(function () use ($sale, $data) {
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            abort_if($locked->status !== 'paid', 422, 'កែបានតែវិក្កយបត្រដែលបង់រួចប៉ុណ្ណោះ');

            $riel = (bool) ($data['in_riel'] ?? ($locked->in_riel && $locked->payment_method === $data['payment_method']));
            if ($locked->payment_method !== $data['payment_method'] || $locked->in_riel !== $riel) {
                // The cash handed over and the change belong to the old choice.
                $locked->update(['payment_method' => $data['payment_method'], 'received_usd' => null, 'received_khr' => null] + Sale::paidIn($riel));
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
}
