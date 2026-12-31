<?php

namespace App\Support;

use App\Models\BankPayment;
use App\Models\Order;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;

/**
 * The Telegram group where ABA's bot (PayWay by ABA) writes every payment.
 * Only the group an owner has chosen with /aba counts, and in it only that one bot: anybody can type "$5 paid by".
 */
class BankGroup
{
    private const GROUP = 'bank_group';

    private const SENDER = 'bank_sender'; // these two are not in Setting::DEFAULTS, so no browser gets them

    /** "$2.75 paid by NAME (*123) on Dec 31, 07:44 PM via ABA PAY at SHOP. Trx. ID: 123, APV: 456." */
    private const MESSAGE = '/^\s*(\$|USD|៛|KHR)?\s*(\d[\d,]*(?:\.\d{1,2})?)\s*(\$|USD|៛|KHR)?\s+paid by\s+(.+?)\s+on\s.+?Trx\.?\s*ID:?\s*(\w+)(?:,?\s*APV:?\s*(\w+))?/su';

    public function __construct(private TelegramBot $bot) {}

    public static function ready(): bool
    {
        return self::setting(self::GROUP) !== null;
    }

    /** @return array{currency: string, amount: int, payer: string, trx_id: string, apv: ?string}|null */
    public static function read(string $text): ?array
    {
        if (! preg_match(self::MESSAGE, $text, $m) || ($sign = $m[1] ?: $m[3]) === '') {
            return null;
        }
        $riel = in_array($sign, ['៛', 'KHR'], true);
        $amount = (float) str_replace(',', '', $m[2]);

        return ['currency' => $riel ? 'KHR' : 'USD', 'amount' => (int) round($riel ? $amount : $amount * 100),
            'payer' => mb_substr($m[4], 0, 150), 'trx_id' => $m[5], 'apv' => $m[6] ?? null];
    }

    /** A message in any group the bot is in. */
    public function heard(array $message): void
    {
        $chat = (string) data_get($message, 'chat.id');
        $text = (string) data_get($message, 'text');
        if (preg_match('/^\/aba(@\w+)?\s*$/', $text)) {
            $this->choose($chat, (string) data_get($message, 'from.id'));

            return;
        }
        if ($chat !== self::setting(self::GROUP)) {
            return;
        }
        if ($new = data_get($message, 'migrate_to_chat_id')) { // Telegram gave the group another number
            $this->keep(self::GROUP, (string) $new);

            return;
        }

        $from = (string) data_get($message, 'from.id');
        $known = self::setting(self::SENDER);
        $isBank = data_get($message, 'from.is_bot') === true && ! isset($message['sender_chat']) && ! isset($message['forward_origin'])
            && ($known ? $known === $from : str_contains(strtolower(data_get($message, 'from.first_name').' '.data_get($message, 'from.username')), 'payway'));
        if (! $isBank) {
            return;
        }
        if (! $read = self::read($text)) {
            if (str_contains($text, 'paid by')) {
                $this->say($chat, '⚠️ ខ្ញុំអានចំនួនប្រាក់ក្នុងសារខាងលើមិនបានទេ។ សូមពិនិត្យដោយខ្លួនឯង ហើយផ្ញើរូបសារនេះទៅអ្នកធ្វើប្រព័ន្ធ។');
            }

            return;
        }

        // The same message can come twice.
        $payment = BankPayment::firstOrCreate(['trx_id' => $read['trx_id']], $read + [
            'paid_at' => Carbon::createFromTimestamp((int) data_get($message, 'date', time()), config('app.timezone')),
        ]);
        if (! $known) {
            $this->keep(self::SENDER, $from);
            $this->say($chat, "✅ ខ្ញុំអានសារ ABA បានហើយ៖ {$payment->money}។ ចាប់ពីពេលនេះ POS នឹងដឹងពេលប្រាក់ចូល។");
        }
        if ($payment->wasRecentlyCreated && ! $this->belongsToSale($payment)) {
            $this->suggestOrder($payment);
        }
    }

    /** Only an owner, by the Telegram account linked in Settings, says which group it is. */
    private function choose(string $chat, string $from): void
    {
        $user = $from === '' ? null : User::query()->where('is_active', true)->firstWhere('telegram_chat_id', $from);
        if (! $user?->isOwner()) {
            $this->say($chat, 'សូមឱ្យម្ចាស់ហាងវាយ /aba ពីគណនី Telegram ដែលបានភ្ជាប់ក្នុង Admin → ការកំណត់ → «ភ្ជាប់ Telegram»។');

            return;
        }
        $this->keep(self::GROUP, $chat);
        Setting::query()->whereKey(self::SENDER)->delete();
        $this->say($chat, '✅ បានជ្រើស Group នេះសម្រាប់ប្រាក់ចូលពី ABA។ ពេលមានសារប្រាក់ចូលលើកដំបូង ខ្ញុំនឹងប្រាប់នៅទីនេះថាអានបាន។');
    }

    /** Staff were faster than the message: the sale is already there, so nobody else may be helped with this money. */
    private function belongsToSale(BankPayment $payment): bool
    {
        $sale = Sale::query()->where(['payment_method' => 'aba', 'status' => 'paid', 'in_riel' => $payment->currency === 'KHR'])
            ->where('created_at', '>=', now()->subMinutes(3))->doesntHave('bankPayment')->orderBy('id')->get()
            ->first(fn (Sale $sale) => BankPayment::asked($sale->total, $sale->in_riel) === $payment->only(['currency', 'amount']));

        return $sale !== null && $payment->update(['sale_id' => $sale->id]);
    }

    /** Tells staff which website orders cost exactly this. They decide: a customer at the till can pay the same amount. */
    private function suggestOrder(BankPayment $payment): void
    {
        $orders = Order::query()->where('status', 'new')->where('created_at', '>=', now()->subDays(2))->latest('id')->get()
            ->filter(fn (Order $order) => BankPayment::asked($order->total, $payment->currency === 'KHR') === $payment->only(['currency', 'amount']))->take(5);
        if ($orders->isEmpty()) {
            return;
        }
        $text = "💰 ABA៖ ប្រាក់ចូល {$payment->money} ពី {$payment->payer}\nស្មើនឹងការបញ្ជាទិញខាងក្រោម។ បើត្រូវជាភ្ញៀវនេះ សូមចុចដើម្បីទទួល៖";
        $buttons = $orders->map(fn (Order $order) => [['text' => "{$order->order_no} · {$order->name}", 'callback_data' => "aba:{$order->id}"]])->values()->all();
        foreach (User::query()->where('is_active', true)->whereNotNull('telegram_chat_id')->pluck('telegram_chat_id') as $chat) {
            $this->say($chat, $text, ['reply_markup' => ['inline_keyboard' => $buttons]]);
        }
    }

    private function say(string $chat, string $text, array $more = []): void
    {
        try {
            $this->bot->call('sendMessage', ['chat_id' => $chat, 'text' => $text] + $more);
        } catch (RequestException|ConnectionException) {
            logger()->warning('Telegram did not take a message about a bank payment');
        }
    }

    private function keep(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    private static function setting(string $key): ?string
    {
        return Setting::query()->whereKey($key)->value('value');
    }
}
