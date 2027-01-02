<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\Order;
use App\Support\Khqr;
use App\Support\Push;
use App\Support\TelegramBot;
use Illuminate\Support\Facades\DB;

/** Accepts or cancels a website order, once. The admin pages and the Telegram bot both use this. */
class SettleOrder
{
    public function __construct(private RecordSale $record, private TelegramBot $bot, private Push $push) {}

    /**
     * Turns the order into a sale with an invoice: paid now, or cash on delivery still to be received.
     * $inRiel: null when nobody said it (buttons in Telegram); KHQR is then paid in riel, as the code sent to the customer asks.
     * Without a user it is the money itself, $bankPayment, that settles the order.
     */
    public function accept(Order $order, string $paymentMethod, ?float $deliveryFee, ?int $userId, ?bool $inRiel = null, ?int $bankPayment = null): void
    {
        $inRiel ??= isset(Khqr::BANKS[$paymentMethod]);
        DB::transaction(function () use ($order, $paymentMethod, $deliveryFee, $userId, $inRiel, $bankPayment) {
            $locked = $this->lockNew($order);
            $items = $locked->items;
            abort_if($items->contains('product_id', null), 422, 'ទំនិញមួយក្នុងការបញ្ជាទិញនេះត្រូវបានលុបចេញពីបញ្ជី។ សូមលក់តាម POS រួចបោះបង់ការបញ្ជាទិញនេះ។');

            // Only when the website could not tell the fee yet.
            if ($locked->delivery_fee === null && $deliveryFee !== null) {
                $fee = round($deliveryFee, 2);
                $locked->fill(['delivery_fee' => $fee, 'total' => round($locked->subtotal - $locked->discount + $fee, 2)]);
            }

            $sale = ($this->record)([
                'items' => $items->map->only(['product_id', 'quantity', 'free_quantity', 'unit_price'])->all(),
                'discount' => $locked->discount,
                // Their number can be written differently in the list of customers.
                'customer_id' => $locked->discount_percent > 0 ? Customer::withDiscount($locked->name, $locked->phone)?->id : null,
                'customer_name' => $locked->name,
                'customer_phone' => $locked->phone,
                'customer_address' => in_array($locked->address, [Order::ON_THE_MAP, Order::AT_THE_SHOP], true) ? null : $locked->address,
                'channel' => 'website',
                'payment_method' => $paymentMethod,
                'status' => $paymentMethod === 'cod' ? 'unpaid' : 'paid',
                'in_riel' => $inRiel,
                'asked' => $locked->total,
                'bank_payment_id' => $bankPayment,
                // The delivery fee goes to the driver, so it is written down but not counted as a sale.
                'note' => $locked->order_no.($locked->delivery_fee > 0 ? sprintf(' · ថ្លៃដឹក $%.2f (មិនរាប់ក្នុងសរុប)', $locked->delivery_fee) : ''),
                'below_zero' => true, // staff are warned when the recorded stock is short
            ], $userId);

            $locked->update(['status' => 'done', 'sale_id' => $sale->id, 'user_id' => $userId]);
        });

        $this->push->news();
        $settled = $order->fresh();
        $this->bot->removeKhqr($settled);
        $this->bot->tellCustomer($settled);
    }

    public function cancel(Order $order, int $userId): void
    {
        DB::transaction(fn () => $this->lockNew($order)->update(['status' => 'cancelled', 'user_id' => $userId]));

        $this->push->news();
        $this->bot->removeKhqr($order->fresh());
    }

    private function lockNew(Order $order): Order
    {
        $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
        abort_if($locked->status !== 'new', 422, 'ការបញ្ជាទិញនេះបានដោះស្រាយរួចហើយ');

        return $locked;
    }
}
