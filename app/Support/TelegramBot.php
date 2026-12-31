<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Talks to Telegram's Bot API. Without a token it does nothing. */
class TelegramBot
{
    /** What the buttons offer: the ways of Sale::PAYMENTS, and cash on delivery. */
    public const METHODS = ['aba' => 'KHQR ABA', 'acleda' => 'KHQR AC', 'cash' => 'សាច់ប្រាក់', 'cod' => 'មិនទាន់បង់ (បង់ពេលទទួល)'];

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

    /** Sends the customer the shop's KHQR card with the amount in it, as the shop's own account. */
    public function askToPay(Order $order): void
    {
        if (! $this->enabled() || ! $khqr = Khqr::forOrder($order)) {
            return;
        }

        try {
            $sent = Http::connectTimeout(3)->timeout(10)->attach('photo', KhqrCard::png($khqr), $order->order_no.'.png')->post($this->url('sendPhoto'), [
                'business_connection_id' => $order->telegram_connection,
                'chat_id' => $order->telegram_chat_id,
                'caption' => implode("\n", [
                    "សូមអរគុណ! នេះជា QR សម្រាប់បង់ប្រាក់ {$order->order_no}",
                    $khqr['currency'] === Khqr::RIEL
                        ? sprintf('សរុប៖ %s ៛ ($%.2f)', number_format($khqr['riel']), $khqr['usd'])
                        : sprintf('សរុប៖ $%.2f (%s ៛)', $khqr['usd'], number_format($khqr['riel'])),
                    ...($order->delivery_fee === null ? ['ថ្លៃដឹកមិនទាន់រាប់បញ្ចូល។ ហាងនឹងប្រាប់អ្នក។'] : []),
                    '',
                    'ស្កេនដោយ app ធនាគារណាក៏បាន។ ចំនួនប្រាក់មានស្រាប់ មិនបាច់វាយទេ។ QR ប្រើបាន 24 ម៉ោង។',
                    'បង់រួច សូមផ្ញើរូបបញ្ជាក់មកទីនេះ។',
                ]),
            ])->throw();
            $order->update(['khqr_message_id' => $sent->json('result.message_id')]);
        } catch (RequestException|ConnectionException) {
            logger()->warning('Telegram did not send the KHQR code of '.$order->order_no);
        }
    }

    /** Takes the KHQR code out of the customer's chat once the order is settled, so that nobody pays it again. */
    public function removeKhqr(Order $order): void
    {
        if (! $this->enabled() || ! $order->khqr_message_id) {
            return;
        }

        try {
            $this->call('deleteBusinessMessages', ['business_connection_id' => $order->telegram_connection, 'message_ids' => [$order->khqr_message_id]]);
            $order->update(['khqr_message_id' => null]);
        } catch (RequestException) {
            $this->closeKhqr($order); // the shop did not allow deleting, or the picture is older than 48 hours
        } catch (ConnectionException) {
            logger()->warning('Telegram did not delete the KHQR code of '.$order->order_no);
        }
    }

    /** Puts a card without a code in place of the KHQR picture. Changing a message needs no right to delete. */
    private function closeKhqr(Order $order): void
    {
        $paid = $order->sale?->status === 'paid';

        try {
            Http::connectTimeout(3)->timeout(10)
                ->attach('card', KhqrCard::closed($paid ? 'PAID' : 'CLOSED', $order->order_no), $order->order_no.'.png')
                ->post($this->url('editMessageMedia'), [
                    'business_connection_id' => $order->telegram_connection,
                    'chat_id' => $order->telegram_chat_id,
                    'message_id' => $order->khqr_message_id,
                    'media' => json_encode(['type' => 'photo', 'media' => 'attach://card', 'caption' => ($paid ? '✅ បានបង់រួច' : 'QR នេះលែងប្រើហើយ')." · {$order->order_no}"]),
                ])->throw();
            $order->update(['khqr_message_id' => null]);
        } catch (RequestException|ConnectionException) {
            logger()->warning('Telegram did not remove the KHQR code of '.$order->order_no);
        }
    }

    /**
     * Confirms an accepted order in the chat where the customer sent it, written as the shop's own account.
     * Only possible when that account has connected the bot, and within a day of the customer's last message.
     */
    public function tellCustomer(Order $order): void
    {
        if (! $this->enabled() || ! $order->telegram_chat_id || $order->customer_told_at) {
            return;
        }

        try {
            $this->call('sendMessage', [
                'business_connection_id' => $order->telegram_connection,
                'chat_id' => $order->telegram_chat_id,
                'text' => $this->confirmation($order),
            ]);
            $order->update(['customer_told_at' => now()]);
        } catch (RequestException|ConnectionException) {
            logger()->warning('Telegram did not confirm '.$order->order_no.' to the customer');
        }
    }

    public function confirmation(Order $order): string
    {
        return implode("\n", [
            Setting::values()['shop_name']." បានទទួលការបញ្ជាទិញ {$order->order_no} របស់អ្នកហើយ ✅",
            '',
            ...$this->items($order),
            ...$this->discount($order),
            'ថ្លៃដឹក៖ '.($order->delivery_fee === null ? 'មិនទាន់រាប់បញ្ចូល' : sprintf('$%.2f', $order->delivery_fee)),
            sprintf('សរុប៖ $%.2f', $order->total).($order->sale?->status === 'paid' ? ' (បានបង់រួច)' : ' (បង់ពេលទទួលទំនិញ)'),
            "វិក្កយបត្រ៖ {$order->sale?->invoice_no}",
            '',
            "ដឹកទៅ៖ {$order->name} · {$order->phone}",
            "{$order->deliveryText()} · {$order->address}",
            ...($order->mapUrl() ? [$order->mapUrl()] : []),
            '',
            'សូមពិនិត្យព័ត៌មានខាងលើ។ បើមានអ្វីខុស សូមប្រាប់យើងភ្លាម។ អរគុណ!',
        ]);
    }

    /** The order as it stands now, with the buttons that still make sense. $asking: a button that needs a second tap. */
    public function message(Order $order, ?string $asking = null): array
    {
        $order->loadMissing(['items.product:id,stock', 'sale:id,invoice_no,payment_method', 'user:id,name']);
        $open = fn (string $text, string $path) => [['text' => $text, 'url' => url($path)]];
        $button = fn (string $text, string $does) => ['text' => $text, 'callback_data' => "{$does}:{$order->id}"];
        $admin = $open('បើកក្នុង Admin', "/admin/orders/{$order->order_no}");

        [$end, $keyboard] = match (true) {
            $order->status === 'cancelled' => ["❌ បានបោះបង់ដោយ {$order->user?->name}", [$admin]],
            $order->status === 'done' => [
                ($order->user ? "✅ ទទួលដោយ {$order->user->name}" : '✅ ប្រាក់ចូលហើយ ទទួលដោយស្វ័យប្រវត្តិ')."\n".(self::METHODS[$order->sale?->payment_method] ?? '')." · {$order->sale?->invoice_no}"
                    .($order->customer_told_at ? "\n📨 បានផ្ញើសារបញ្ជាក់ទៅភ្ញៀវ" : ''),
                [
                    ...($order->sale ? [$open('មើល '.$order->sale->invoice_no, "/admin/sales/{$order->sale->id}")] : []),
                    ...($order->customer_told_at ? [] : [$open('ផ្ញើសារបញ្ជាក់ទៅភ្ញៀវ', "/admin/orders/{$order->order_no}")]),
                ],
            ],
            $asking === 'cancel' => ['❓ បោះបង់ការបញ្ជាទិញនេះមែនទេ?', [[$button('មែន បោះបង់', 'do-cancel'), $button('← ត្រឡប់', 'back')]]],
            isset(self::METHODS[$asking]) => [
                $asking === 'cod' ? '❓ ចេញវិក្កយបត្រ ដោយភ្ញៀវមិនទាន់បង់មែនទេ?' : sprintf('❓ ទទួលបាន $%.2f តាម %s ហើយមែនទេ?', $order->total, self::METHODS[$asking]),
                [[$button('មែន ចេញវិក្កយបត្រ', "do-{$asking}"), $button('← ត្រឡប់', 'back')]],
            ],
            default => ['ភ្ញៀវបង់ប្រាក់ហើយតាម៖', [
                [$button('KHQR ABA', 'aba'), $button('KHQR AC', 'acleda')],
                [$button('សាច់ប្រាក់', 'cash'), $button('មិនទាន់បង់', 'cod')],
                [$button('បោះបង់', 'cancel'), ...$admin],
            ]],
        };

        return [
            'text' => $this->text($order)."\n\n".$end
                .($order->status !== 'new' && $order->khqr_message_id ? "\n⚠️ QR នៅក្នុង chat ភ្ញៀវ។ សូមលុបវាដោយដៃ។" : ''),
            'reply_markup' => ['inline_keyboard' => $keyboard],
            'link_preview_options' => ['is_disabled' => true],
        ];
    }

    private function discount(Order $order): array
    {
        return $order->discount > 0 ? [sprintf('បញ្ចុះតម្លៃ %s%%៖ -$%.2f', $order->discount_percent, $order->discount)] : [];
    }

    private function text(Order $order): string
    {
        $lines = ["🛍 ការបញ្ជាទិញ {$order->order_no}", ...$this->items($order, $order->status === 'new'), ...$this->discount($order)];
        $lines[] = 'ថ្លៃដឹក៖ '.($order->delivery_fee === null ? 'មិនទាន់កំណត់ (បញ្ចូលបានក្នុង Admin)' : sprintf('$%.2f', $order->delivery_fee));
        $lines[] = sprintf('សរុប៖ $%.2f', $order->total);
        $lines[] = '';
        $lines[] = "{$order->name} · {$order->phone}";
        $lines[] = "{$order->deliveryText()} · {$order->address}";
        if ($order->mapUrl()) {
            $lines[] = "📍 {$order->mapUrl()}";
        }
        if ($order->note) {
            $lines[] = "ចំណាំ៖ {$order->note}";
        }

        return implode("\n", $lines);
    }

    private function items(Order $order, bool $warn = false): array
    {
        $lines = [];
        foreach ($order->items->take(self::MAX_LINES) as $item) {
            $lines[] = sprintf('• %s × %d%s = $%.2f', mb_strimwidth($item->product_name, 0, 90, '…'), $item->quantity, $item->free_quantity ? " (ថែម {$item->free_quantity})" : '', $item->line_total);
            if ($warn && ($item->product?->stock ?? 0) < $item->quantity) {
                $lines[] = '   ⚠️ '.($item->product ? "ស្តុកមាន {$item->product->stock}" : 'ទំនិញត្រូវបានលុប');
            }
        }
        if (($more = $order->items->count() - self::MAX_LINES) > 0) {
            $lines[] = "… និង {$more} មុខទៀត";
        }

        return $lines;
    }

    private function url(string $method): string
    {
        return 'https://api.telegram.org/bot'.config('services.telegram.token').'/'.$method;
    }
}
