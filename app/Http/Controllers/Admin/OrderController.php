<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SettleOrder;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Sale;
use App\Models\User;
use App\Support\Khqr;
use App\Support\LiveStamp;
use App\Support\Push;
use App\Support\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

        // Only orders with an invoice, unless someone asks for the others or searches.
        $status = $data['status'] ?? (($data['search'] ?? null) ? null : 'done');

        return response()->json(
            Order::query()->withSum('items as items_count', 'quantity')->withCasts(['items_count' => 'integer'])
                ->when($status, fn ($q, $s) => $q->where('status', $s))
                ->when($data['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                    ->where('order_no', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
                ->orderByDesc('id')->paginate(24)
        );
    }

    /** For the number in the menu, and the sound. When the Telegram bot already tells staff about new orders, there is no number. */
    public function waiting(Request $request, TelegramBot $bot, Push $push): JsonResponse
    {
        $told = $bot->enabled() && User::query()->where('is_active', true)->whereNotNull('telegram_chat_id')->exists();

        return response()->json([
            'count' => $told ? 0 : Order::query()->where('status', 'new')->count(),
            'stamp' => LiveStamp::admin(), // tells open pages that there is something new
            'recent' => Order::news(),
        ] + $push->pace($request->user(), $request->string('push')->toString()));
    }

    /** Small, for the Android app, also while it is closed (OrderWatch.kt there). push: the name by which the server tells it about orders. */
    public function pulse(Request $request, Push $push): JsonResponse
    {
        return response()->json(['recent' => Order::news()] + $push->pace($request->user(), $request->string('push')->toString()));
    }

    /** Someone stopped the sound: it stops on every device. */
    public function seen(Request $request): Response
    {
        Order::markSeen($request->validate(['ids' => 'required|array|max:60', 'ids.*' => 'integer'])['ids']);

        return response()->noContent();
    }

    public function show(Order $order): JsonResponse
    {
        Order::markSeen([$order->id]);
        $order->load(['items.product:id,stock,images', 'sale:id,invoice_no,status', 'user:id,name']);
        $accepted = in_array($order->progress(), ['paid', 'confirmed'], true);

        // Ready to send by hand, when the bot could not.
        return response()->json($order->toArray() + ['customer_message' => $accepted ? app(TelegramBot::class)->confirmation($order) : null]);
    }

    /** The shop's KHQR card with the amount of this order, to send by hand. */
    public function khqr(Request $request, Order $order): Response
    {
        $data = $request->validate(KhqrController::CHOICE);
        $open = in_array($order->progress(), ['new', 'confirmed'], true);

        return KhqrController::card($open ? Khqr::forOrder($order, $data['bank'] ?? 'aba', $data['currency'] ?? Khqr::RIEL) : null);
    }

    /** Turns the order into a sale: paid now, or cash on delivery still to be received. */
    public function accept(Request $request, Order $order, SettleOrder $settle): JsonResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in([...Sale::PAYMENTS, 'cod'])],
            'delivery_fee' => 'nullable|numeric|between:0,1000', // when the website could not tell it yet
            'in_riel' => 'sometimes|boolean',
        ]);
        $settle->accept($order, $data['payment_method'], isset($data['delivery_fee']) ? (float) $data['delivery_fee'] : null, $request->user()->id, isset($data['in_riel']) ? (bool) $data['in_riel'] : null);

        return $this->show($order->fresh());
    }

    public function cancel(Request $request, Order $order, SettleOrder $settle): JsonResponse
    {
        $settle->cancel($order, $request->user()->id);

        return $this->show($order->fresh());
    }
}
