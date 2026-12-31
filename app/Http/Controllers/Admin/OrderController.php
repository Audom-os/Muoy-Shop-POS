<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordSale;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Sale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Orders from the website, waiting for the shop to accept or cancel them. */
class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|in:new,done,cancelled',
        ]);

        return response()->json(
            Order::query()->withSum('items as items_count', 'quantity')->withCasts(['items_count' => 'integer'])
                ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($data['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                    ->where('order_no', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
                ->orderByDesc('id')->paginate(24)
        );
    }

    /** For the number in the menu. */
    public function waiting(): JsonResponse
    {
        return response()->json(['count' => Order::query()->where('status', 'new')->count()]);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json($order->load(['items.product:id,stock,images', 'sale:id,invoice_no,status', 'user:id,name']));
    }

    /** Turns the order into a sale: paid now, or cash on delivery still to be received. */
    public function accept(Request $request, Order $order, RecordSale $record): JsonResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in([...Sale::PAYMENTS, 'cod'])],
            'delivery_fee' => 'nullable|numeric|between:0,1000', // when the website could not tell it yet
        ]);

        DB::transaction(function () use ($request, $order, $data, $record) {
            $locked = $this->lockNew($order);
            $items = $locked->items;
            abort_if($items->contains('product_id', null), 422, 'ទំនិញមួយក្នុងការបញ្ជាទិញនេះត្រូវបានលុបចេញពីបញ្ជី។ សូមលក់តាម POS រួចបោះបង់ការបញ្ជាទិញនេះ។');

            if ($locked->delivery_fee === null && isset($data['delivery_fee'])) {
                $fee = round((float) $data['delivery_fee'], 2);
                $locked->fill(['delivery_fee' => $fee, 'total' => round($locked->subtotal + $fee, 2)]);
            }

            $sale = $record([
                'items' => $items->map->only(['product_id', 'quantity', 'unit_price'])->all(),
                'customer_name' => $locked->name,
                'customer_phone' => $locked->phone,
                'customer_address' => $locked->address,
                'channel' => 'website',
                'payment_method' => $data['payment_method'],
                'status' => $data['payment_method'] === 'cod' ? 'unpaid' : 'paid',
                // The delivery fee goes to the driver, so it is written down but not counted as a sale.
                'note' => $locked->order_no.($locked->delivery_fee > 0 ? sprintf(' · ថ្លៃដឹក $%.2f (មិនរាប់ក្នុងសរុប)', $locked->delivery_fee) : ''),
                'below_zero' => true, // the page warns when the recorded stock is short
            ], $request->user()->id);

            $locked->update(['status' => 'done', 'sale_id' => $sale->id, 'user_id' => $request->user()->id]);
        });

        return $this->show($order->fresh());
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        DB::transaction(fn () => $this->lockNew($order)->update(['status' => 'cancelled', 'user_id' => $request->user()->id]));

        return $this->show($order->fresh());
    }

    private function lockNew(Order $order): Order
    {
        $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
        abort_if($locked->status !== 'new', 422, 'ការបញ្ជាទិញនេះបានដោះស្រាយរួចហើយ');

        return $locked;
    }
}
