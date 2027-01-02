<?php

namespace App\Support;

use App\Models\PushDevice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Tells phones and browsers that there is something new, so that they need not ask. The server at Vercel costs memory for as
 * long as it is awake, and it falls asleep five minutes after the last question: who asks all day keeps it awake all day.
 * Phones are reached through Firebase, with a key the shop made itself; browsers through their own push service, with a key
 * made here. A message only says that there is news. What it is, the device asks with its login.
 */
class Push
{
    private const FIREBASE = 'push_firebase'; // neither this nor the next is in Setting::DEFAULTS, so no browser gets them

    private const WEB = 'push_web';

    private const PACKAGE = 'com.muoyshop.muoy_shop';

    /** Where browsers have their push services. Anything else could be an address inside some other network. */
    private const SERVICES = '#^https://(fcm\.googleapis\.com|[\w.-]+\.push\.services\.mozilla\.com|[\w.-]+\.notify\.windows\.com|web\.push\.apple\.com)/[^\s]+$#';

    /** Seconds that an order waits for a device without Internet. */
    private const KEEP = 14400;

    /** Set while messages to phones fail: then they ask by themselves again. */
    private const DOWN = 'firebase-down';

    /** After how many seconds a device asks: when it is told by itself (only in case a message got lost), when it is not, and then at night. */
    private const TOLD = 10800;

    private const UNTOLD = 30;

    private const NIGHT = 1800;

    private const NIGHT_HOURS = [22, 7];

    private ?string $due = null;

    // ---- Settings

    /** What the settings page may see: everything but the key. */
    public function status(): array
    {
        $count = PushDevice::query()->toBase()->groupBy('kind')->selectRaw('kind, count(*) as n')->pluck('n', 'kind');

        return ['project' => $this->saved(self::FIREBASE)['app']['project_id'] ?? null, 'phones' => (int) ($count['app'] ?? 0), 'browsers' => (int) ($count['web'] ?? 0)];
    }

    /**
     * The two files from Firebase, in any order: the key of the service account, and google-services.json.
     *
     * @param  string[]  $files
     */
    public function connect(array $files): void
    {
        $files = collect($files)->map(fn (string $text) => json_decode($text, true))->filter(fn ($file) => is_array($file));
        $account = $files->first(fn (array $file) => ($file['type'] ?? null) === 'service_account');
        $google = $files->first(fn (array $file) => isset($file['project_info']));
        if (! isset($account['private_key'], $account['client_email'], $account['project_id'])) {
            $this->fail('ខ្វះឯកសារ Private key របស់ Service account');
        }
        if (! $google) {
            $this->fail('ខ្វះឯកសារ google-services.json');
        }
        $client = collect($google['client'] ?? [])->first(fn ($client) => data_get($client, 'client_info.android_client_info.package_name') === self::PACKAGE);
        if (! $client) {
            $this->fail('google-services.json នេះសម្រាប់ App ផ្សេង។ សូមបន្ថែម Android app ឈ្មោះ '.self::PACKAGE.' ក្នុង Firebase រួចទាញយកវាម្ដងទៀត។');
        }
        if (($google['project_info']['project_id'] ?? null) !== $account['project_id']) {
            $this->fail('ឯកសារទាំងពីរមកពី Firebase project ផ្សេងគ្នា');
        }

        $account = ['email' => $account['client_email'], 'project' => $account['project_id'], 'key' => $account['private_key']];
        $check = rescue(fn () => $this->message($account, $this->login($account), ['topic' => 'check'], 'news', check: true), report: false, rescue: fn ($e) => $e instanceof ValidationException ? throw $e : null);
        if (! $check?->successful()) {
            $this->fail('Firebase មិនទទួលសោនេះទេ។ សូមបើក «Firebase Cloud Messaging API (V1)» ក្នុង project រួចសាកម្ដងទៀត។');
        }
        $this->save(self::FIREBASE, [
            'account' => Crypt::encryptString(json_encode($account)),
            'app' => ['project_id' => $account['project'], 'app_id' => $client['client_info']['mobilesdk_app_id'] ?? '',
                'api_key' => $client['api_key'][0]['current_key'] ?? '', 'sender_id' => (string) ($google['project_info']['project_number'] ?? '')],
        ]);
        $this->startAgain();
    }

    public function disconnect(): void
    {
        Setting::query()->whereKey(self::FIREBASE)->delete();
        $this->startAgain();
    }

    /** The addresses of phones belong to one Firebase project. They ask, learn that they are not told any more, and register again. */
    private function startAgain(): void
    {
        PushDevice::query()->where('kind', 'app')->delete();
        Cache::forget(self::FIREBASE);
        Cache::forget(self::DOWN);
    }

    private function saved(string $key): ?array
    {
        return json_decode(Setting::query()->whereKey($key)->value('value') ?? '', true);
    }

    private function save(string $key, array $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
    }

    // ---- Devices

    /** What a device needs to get an address. Nothing of this is secret. */
    public function keys(): array
    {
        return ['firebase' => $this->saved(self::FIREBASE)['app'] ?? null, 'web' => $this->web()['public'] ?? null];
    }

    /** Gives the short name by which the device says later that it is told. */
    public function keep(User $user, string $kind, string $address): string
    {
        if ($kind === 'web' && ! preg_match(self::SERVICES, $address)) {
            throw ValidationException::withMessages(['address' => 'Browser នេះទទួលដំណឹងមិនបានទេ']);
        }

        return PushDevice::updateOrCreate(['hash' => sha1($address)], ['user_id' => $user->id, 'kind' => $kind, 'address' => $address])->hash;
    }

    public function forget(User $user, string $address): void
    {
        PushDevice::query()->where('hash', sha1($address))->where('user_id', $user->id)->delete();
    }

    /**
     * For a device that asks for orders, by the name it was given: whether news reaches it by itself, and when to ask again.
     *
     * @return array{pushed: bool, every: int}
     */
    public function pace(User $user, ?string $hash): array
    {
        $kind = $hash ? PushDevice::query()->where('hash', $hash)->where('user_id', $user->id)->value('kind') : null;
        $pushed = $kind === 'web' || ($kind === 'app' && ! Cache::has(self::DOWN));
        $night = now()->hour >= self::NIGHT_HOURS[0] || now()->hour < self::NIGHT_HOURS[1];
        if (! $pushed && ! $night) {
            return ['pushed' => false, 'every' => self::UNTOLD];
        }
        // Long waits end at the same moment for all devices, so that the server wakes once for all of them.
        $wait = $pushed ? self::TOLD : self::NIGHT;
        $left = $wait - now()->timestamp % $wait;

        return ['pushed' => $pushed, 'every' => $left < 300 ? $left + $wait : $left];
    }

    // ---- News

    /** A customer ordered: rings everywhere. */
    public function order(): void
    {
        $this->later('order');
    }

    /** Something else changed: open apps bring their lists up to date, and what someone has seen stops ringing. */
    public function news(): void
    {
        $this->later('news');
    }

    /** To hear whether it works. Gives the number of phones it was sent to. */
    public function test(): int
    {
        return $this->send('test');
    }

    /** Once, after the answer, so nobody waits for it and everything is in the database. */
    private function later(string $what): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        $first = $this->due === null;
        if ($this->due !== 'order') {
            $this->due = $what;
        }
        if ($first) {
            defer(function () {
                $what = $this->due;
                $this->due = null;
                rescue(fn () => $this->send($what));
            })->always();
        }
    }

    private function send(string $what): int
    {
        $devices = PushDevice::query()->whereRelation('user', 'is_active', true)
            // A browser must show a message for everything it is told, so it only hears of orders.
            ->when($what !== 'order', fn ($q) => $q->where('kind', 'app'))->get();
        $account = $devices->contains('kind', 'app') ? $this->account() : null;
        $token = $account ? rescue(fn () => $this->token($account)) : null;
        if ($devices->contains('kind', 'app') && $token === null) {
            Cache::put(self::DOWN, true, 3600);
        }
        $web = $devices->contains('kind', 'web') ? $this->web() : null;
        $devices = $devices->filter(fn (PushDevice $d) => $d->kind === 'app' ? $token !== null : $web !== null)->keyBy('id');
        if ($devices->isEmpty()) {
            return 0;
        }

        $answers = Http::pool(fn (Pool $pool) => $devices->map(fn (PushDevice $d) => $d->kind === 'app'
            ? $this->message($account, $token, ['token' => $d->address], $what, $pool->as((string) $d->id))
            : $pool->as((string) $d->id)->connectTimeout(3)->timeout(6)->withHeaders([
                'TTL' => (string) self::KEEP, 'Urgency' => 'high', 'Topic' => $what, 'Authorization' => $this->vapid($web, $d->address),
            ])->withBody('')->post($d->address))->values()->all());

        // Uninstalled, or the browser forgot us (403: it knows another key of ours). Whoever is still there registers again.
        $status = collect($answers)->map(fn ($answer) => $answer instanceof Response ? $answer->status() : 0);
        $gone = $status->filter(fn (int $s, $id) => in_array($s, $devices[$id]->kind === 'web' ? [403, 404, 410] : [400, 404], true));
        PushDevice::query()->whereKey($gone->keys())->delete();
        $bad = $status->diffKeys($gone)->reject(fn (int $s) => $s >= 200 && $s < 300);
        if ($token !== null) {
            $bad->keys()->contains(fn ($id) => $devices[$id]->kind === 'app') ? Cache::put(self::DOWN, true, 3600) : Cache::forget(self::DOWN);
        }
        if ($bad->isNotEmpty()) {
            logger()->warning('Push: '.$bad->count().' not delivered', ['status' => $bad->values()->all()]);
        }

        return $devices->count() - $gone->count() - $bad->count();
    }

    // ---- Firebase

    private function account(): ?array
    {
        try {
            return json_decode(Crypt::decryptString($this->saved(self::FIREBASE)['account'] ?? ''), true);
        } catch (DecryptException) { // not connected, or copied from a computer with another APP_KEY
            return null;
        }
    }

    /** to: a token or a topic. */
    private function message(array $account, string $token, array $to, string $what, $http = null, bool $check = false): mixed
    {
        return ($http ?? Http::createPendingRequest())->connectTimeout(3)->timeout(6)->withToken($token)
            ->post("https://fcm.googleapis.com/v1/projects/{$account['project']}/messages:send", [
                ...($check ? ['validate_only' => true] : []),
                // Google passes on fewer urgent messages to an app that shows nothing for them, so only what rings is urgent.
                'message' => [...$to, 'data' => ['what' => $what], 'android' => ['priority' => $what === 'news' ? 'NORMAL' : 'HIGH', 'ttl' => $what === 'order' ? self::KEEP.'s' : '60s', 'collapse_key' => $what]],
            ]);
    }

    /** Google's pass for an hour. */
    private function token(array $account): string
    {
        if ($kept = Cache::get(self::FIREBASE)) {
            return Crypt::decryptString($kept);
        }
        $token = $this->login($account);
        Cache::put(self::FIREBASE, Crypt::encryptString($token), 3000);

        return $token;
    }

    private function login(array $account): string
    {
        $now = time();
        $words = self::jwt(['alg' => 'RS256', 'typ' => 'JWT'], [
            'iss' => $account['email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
        ]);
        $key = openssl_pkey_get_private($account['key']);
        if (! $key || ! openssl_sign($words, $signature, $key, OPENSSL_ALGO_SHA256)) {
            $this->fail('ឯកសារ Private key ខូច។ សូមបង្កើតថ្មីក្នុង Firebase។');
        }
        try {
            $answer = Http::connectTimeout(3)->timeout(6)->asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $words.'.'.self::base64($signature),
            ]);
        } catch (ConnectionException) {
            $this->fail('Firebase មិនឆ្លើយទេ។ សូមសាកម្ដងទៀត។');
        }

        return $answer->json('access_token') ?? $this->fail('Firebase មិនស្គាល់សោនេះទេ។ សូមបង្កើតថ្មីក្នុង Firebase។');
    }

    // ---- Browsers

    /** Our key for the push services of browsers, made once. Null where this PHP cannot make one. */
    private function web(): ?array
    {
        $saved = $this->saved(self::WEB);
        if (! $saved && $made = $this->makeWebKey()) {
            // Two pages can open at the same moment: both get the key of the first.
            $saved = json_decode(Setting::firstOrCreate(['key' => self::WEB], ['value' => json_encode($made)])->value, true);
        }
        try {
            return $saved ? ['public' => $saved['public'], 'private' => Crypt::decryptString($saved['private'])] : null;
        } catch (DecryptException) { // from a computer with another APP_KEY: old addresses are worth nothing without it
            Setting::query()->whereKey(self::WEB)->delete();
            PushDevice::query()->where('kind', 'web')->delete();

            return null;
        }
    }

    private function makeWebKey(): ?array
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'config' => resource_path('openssl.cnf')]; // PHP on Windows has none of its own
        $key = openssl_pkey_new($options);
        if (! $key || ! openssl_pkey_export($key, $pem, null, $options)) {
            return null;
        }
        ['x' => $x, 'y' => $y] = openssl_pkey_get_details($key)['ec'];

        return ['public' => self::base64("\x04".str_pad($x, 32, "\0", STR_PAD_LEFT).str_pad($y, 32, "\0", STR_PAD_LEFT)), 'private' => Crypt::encryptString($pem)];
    }

    private function vapid(array $web, string $address): string
    {
        $url = parse_url($address);
        $words = self::jwt(['typ' => 'JWT', 'alg' => 'ES256'], ['aud' => "{$url['scheme']}://{$url['host']}", 'exp' => time() + 3600, 'sub' => url('/')]);
        openssl_sign($words, $signature, $web['private'], OPENSSL_ALGO_SHA256) ?: throw new RuntimeException('The web push key does not sign');

        return "vapid t=$words.".self::base64(self::plain($signature)).", k={$web['public']}";
    }

    /** OpenSSL wraps the two numbers of a signature (DER); a JWT wants them bare, 32 bytes each. */
    private static function plain(string $der): string
    {
        $at = 3; // 30 length 02
        $numbers = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$at]);
            $numbers .= str_pad(ltrim(substr($der, $at + 1, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += $length + 2;
        }

        return $numbers;
    }

    private static function jwt(array $head, array $claims): string
    {
        return self::base64(json_encode($head)).'.'.self::base64(json_encode($claims, JSON_UNESCAPED_SLASHES));
    }

    private static function base64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function fail(string $reason): never
    {
        throw ValidationException::withMessages(['files' => $reason]);
    }
}
