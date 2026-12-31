<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Talks to Telegram's Bot API. Without a token it does nothing. */
class TelegramBot
{
    /** What the buttons offer: the ways of Sale::PAYMENTS, and cash on delivery. */
    public const METHODS = ['aba' => 'ABA', 'acleda' => 'ACLEDA', 'cash' => 'សាច់ប្រាក់', 'cod' => 'មិនទាន់បង់ (បង់ពេលទទួល)'];

    private const MAX_LINES = 20; // a message holds 4096 characters

    public function enabled(): bool
    {
        return (bool) config('services.telegram.token');
    }

    /** Telegram sends this back with every call, so nobody else can press the buttons. */
    public function secret(): string
    {
        return hash_hmac('sha256', 'telegram-webhook', config('app.key').config('services.telegram.token'));
    }

    /** Calls one method. Throws when Telegram refuses it. */
    public function call(string $method, array $data = []): mixed
    {
        return Http::connectTimeout(3)->timeout(8)->asJson()->post($this->url($method), $data)->throw()->json('result');
    }

    /** Tells every linked account about a new order. An order never fails because Telegram does. */
    public function announce(Order $order): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $chats = User::query()->where('is_active', true)->whereNotNull('telegram_chat_id')->pluck('telegram_chat_id');
            if ($chats->isEmpty()) {
                return;
            }
            $message = $this->message($order);
            $answers = Http::pool(fn (Pool $pool) => $chats->map(fn ($chat) => $pool->connectTimeout(2)->timeout(4)->asJson()
                ->post($this->url('sendMessage'), ['chat_id' => $chat] + $message))->all());
            foreach ($answers as $answer) {
                if ($answer instanceof Throwable || $answer->failed()) {
                    // Not the exception itself: its text holds the address, and so the token.
                    logger()->warning('Telegram did not take the message for '.$order->order_no);
                }
            }
        } catch (Throwable $e) {
            logger()->warning('Telegram: '.$e::class.' for '.$order->order_no);
        }
    }

    /** The order as it stands now, with the buttons that still make sense. $asking: a button that needs a second tap. */
    public function message(Order $order, ?string $asking = null): array
    {
        $order->loadMissing(['items.product:id,stock', 'sale:id,invoice_no,payment_method', 'user:id,name']);
        $open = fn (string $text, string $path) => [['text' => $text, 'url' => url($path)]];
        $button = fn (string $text, string $does) => ['text' => $text, 'callback_data' => "{$does}:{$order->id}"];
        $admin = $open('បើកក្នុង Admin', "/admin/orders/{$order->id}");

        [$end, $keyboard] = match (true) {
            $order->status === 'cancelled' => ["❌ បានបោះបង់ដោយ {$order->user?->name}", [$admin]],
            $order->status === 'done' => [
                "✅ ទទួលដោយ {$order->user?->name}\n".(self::METHODS[$order->sale?->payment_method] ?? '')." · {$order->sale?->invoice_no}",
                $order->sale ? [$open('មើល '.$order->sale->invoice_no, "/admin/sales/{$order->sale->id}")] : [$admin],
            ],
            $asking === 'cancel' => ['❓ បោះបង់ការបញ្ជាទិញនេះមែនទេ?', [[$button('មែន បោះបង់', 'do-cancel'), $button('← ត្រឡប់', 'back')]]],
            isset(self::METHODS[$asking]) => [
                $asking === 'cod' ? '❓ ចេញវិក្កយបត្រ ដោយភ្ញៀវមិនទាន់បង់មែនទេ?' : sprintf('❓ ទទួលបាន $%.2f តាម %s ហើយមែនទេ?', $order->total, self::METHODS[$asking]),
                [[$button('មែន ចេញវិក្កយបត្រ', "do-{$asking}"), $button('← ត្រឡប់', 'back')]],
            ],
            default => ['ភ្ញៀវបង់ប្រាក់ហើយតាម៖', [
                [$button('ABA', 'aba'), $button('ACLEDA', 'acleda'), $button('សាច់ប្រាក់', 'cash')],
                [$button('មិនទាន់បង់', 'cod'), $button('បោះបង់', 'cancel')],
                $admin,
            ]],
        };

        return [
            'text' => $this->text($order)."\n\n".$end,
            'reply_markup' => ['inline_keyboard' => $keyboard],
            'link_preview_options' => ['is_disabled' => true],
        ];
    }

    private function text(Order $order): string
    {
        $lines = ["🛍 ការបញ្ជាទិញ {$order->order_no}"];
        foreach ($order->items->take(self::MAX_LINES) as $item) {
            $lines[] = sprintf('• %s × %d = $%.2f', mb_strimwidth($item->product_name, 0, 90, '…'), $item->quantity, $item->line_total);
            if ($order->status === 'new' && ($item->product?->stock ?? 0) < $item->quantity) {
                $lines[] = '   ⚠️ '.($item->product ? "ស្តុកមាន {$item->product->stock}" : 'ទំនិញត្រូវបានលុប');
            }
        }
        if (($more = $order->items->count() - self::MAX_LINES) > 0) {
            $lines[] = "… និង {$more} មុខទៀត";
        }
        $lines[] = 'ថ្លៃដឹក៖ '.($order->delivery_fee === null ? 'មិនទាន់កំណត់ (បញ្ចូលបានក្នុង Admin)' : sprintf('$%.2f', $order->delivery_fee));
        $lines[] = sprintf('សរុប៖ $%.2f', $order->total);
        $lines[] = '';
        $lines[] = "{$order->name} · {$order->phone}";
        $lines[] = ($order->area === 'siem_reap' ? 'សៀមរាប' : 'តាមខេត្ត')." · {$order->address}";
        if ($order->note) {
            $lines[] = "ចំណាំ៖ {$order->note}";
        }

        return implode("\n", $lines);
    }

    private function url(string $method): string
    {
        return 'https://api.telegram.org/bot'.config('services.telegram.token').'/'.$method;
    }
}
