<?php

namespace App\Http\Controllers;

use App\Actions\SettleOrder;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Support\TelegramBot;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Website orders in Telegram: linking an account to the bot, and the buttons under each order. */
class TelegramController extends Controller
{
    public function __construct(private TelegramBot $bot) {}

    /** A link that ties the Telegram account that opens it to the signed-in account. Works once, for ten minutes. */
    public function link(Request $request): JsonResponse
    {
        abort_unless($this->bot->enabled(), 404);
        abort_unless($request->isSecure(), 422, 'ភ្ជាប់ Telegram បានតែលើវេបសាយពិត (https)');

        try {
            $name = $this->bot->call('getMe')['username'];
            $this->bot->call('setWebhook', [
                'url' => url('/api/telegram'),
                'secret_token' => $this->bot->secret(),
                'allowed_updates' => ['message', 'callback_query'],
            ]);
        } catch (RequestException|ConnectionException) {
            abort(422, 'Telegram មិនទទួល bot នេះទេ។ សូមពិនិត្យ TELEGRAM_BOT_TOKEN។');
        }

        $code = Str::random(40);
        Cache::put("telegram-link:{$code}", $request->user()->id, now()->addMinutes(10));

        return response()->json(['url' => "https://t.me/{$name}?start={$code}"]);
    }

    public function unlink(Request $request): Response
    {
        $request->user()->forceFill(['telegram_chat_id' => null])->save();

        return response()->noContent();
    }

    /** Called by Telegram. Always answers 200 once the secret is right, or Telegram would send the same tap again. */
    public function webhook(Request $request, SettleOrder $settle): Response
    {
        abort_unless($this->bot->enabled() && hash_equals($this->bot->secret(), (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 404);

        try {
            if ($tap = $request->input('callback_query')) {
                $this->tapped($tap, $settle);
            } elseif ($request->input('message.chat.type') === 'private') {
                $this->wrote((string) $request->input('message.chat.id'), (string) $request->input('message.text'));
            }
        } catch (RequestException|ConnectionException) {
            logger()->warning('Telegram did not take an answer');
        }

        return response()->noContent(200);
    }

    private function wrote(string $chat, string $text): void
    {
        $code = Str::match('/^\/start ([A-Za-z0-9]{40})$/', $text);
        $user = $code ? User::query()->where('is_active', true)->find(Cache::pull("telegram-link:{$code}")) : null;

        if ($user) {
            User::query()->where('telegram_chat_id', $chat)->update(['telegram_chat_id' => null]);
            $user->forceFill(['telegram_chat_id' => $chat])->save();
            $answer = "✅ បានភ្ជាប់ជាមួយគណនី {$user->name}។ ការបញ្ជាទិញថ្មីពីវេបសាយនឹងមកទីនេះ។";
        } elseif ($this->staff($chat)) {
            $answer = 'គណនីនេះភ្ជាប់រួចហើយ។ ការបញ្ជាទិញថ្មីពីវេបសាយនឹងមកទីនេះ។';
        } else {
            $answer = trim('Bot នេះសម្រាប់បុគ្គលិកហាង។ សូមទាក់ទងហាង៖ '.Setting::values()['telegram']);
        }
        $this->bot->call('sendMessage', ['chat_id' => $chat, 'text' => $answer]);
    }

    private function tapped(array $tap, SettleOrder $settle): void
    {
        $say = '';
        $user = $this->staff((string) data_get($tap, 'from.id'));
        [$does, $id] = explode(':', data_get($tap, 'data', '')) + [1 => null];
        $order = $user ? Order::query()->find($id) : null;

        if ($order) {
            $asking = null;
            try {
                match (true) {
                    $does === 'do-cancel' => $settle->cancel($order, $user->id),
                    isset(TelegramBot::METHODS[Str::after($does, 'do-')]) && str_starts_with($does, 'do-') => $settle->accept($order, Str::after($does, 'do-'), null, $user->id),
                    default => $asking = $does,
                };
            } catch (HttpException $e) {
                $say = $e->getMessage();
            }
            try {
                $this->bot->call('editMessageText', [
                    'chat_id' => data_get($tap, 'message.chat.id'),
                    'message_id' => data_get($tap, 'message.message_id'),
                ] + $this->bot->message($order->fresh(), $asking));
            } catch (RequestException) {
                // Telegram refuses an edit that changes nothing, for example after a double tap.
            }
        } else {
            $say = $user ? 'រកមិនឃើញការបញ្ជាទិញនេះទេ' : 'គណនី Telegram នេះមិនបានភ្ជាប់ទេ';
        }

        $this->bot->call('answerCallbackQuery', ['callback_query_id' => data_get($tap, 'id'), 'text' => $say, 'show_alert' => $say !== '']);
    }

    private function staff(string $chat): ?User
    {
        return $chat === '' ? null : User::query()->where('is_active', true)->firstWhere('telegram_chat_id', $chat);
    }
}
