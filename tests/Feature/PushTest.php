<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\PushDevice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The server tells phones and browsers about orders, so that they need not ask and it can sleep. */
class PushTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'https://fcm.googleapis.com/fcm/send/abc';

    private array $answers = []; // status by address, 200 otherwise

    private int $read = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.token' => null]);
        $this->travelTo(now()->setTime(12, 0));
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response(['access_token' => 'pass'], 200);
            }

            return Http::response([], $this->answers[$request['message']['token'] ?? $request->url()] ?? 200);
        });
    }

    private function files(string $package = 'com.muoyshop.muoy_shop', string $project = 'muoy-1'): array
    {
        $options = ['private_key_bits' => 2048, 'config' => resource_path('openssl.cnf')];
        openssl_pkey_export(openssl_pkey_new($options), $pem, null, $options);

        return [
            json_encode(['project_info' => ['project_id' => 'muoy-1', 'project_number' => '123'], 'client' => [
                ['client_info' => ['mobilesdk_app_id' => '1:123:android:9', 'android_client_info' => ['package_name' => $package]], 'api_key' => [['current_key' => 'public-key']]],
            ]]),
            json_encode(['type' => 'service_account', 'project_id' => $project, 'client_email' => 'push@muoy-1.iam.gserviceaccount.com', 'private_key' => $pem]),
        ];
    }

    private function connect(): User
    {
        $this->actingAs($owner = User::factory()->create())->postJson('/api/admin/settings/push', ['files' => $this->files()])->assertOk()->assertJsonPath('project', 'muoy-1');

        return $owner;
    }

    private function device(User $user, string $address, string $kind = 'app'): string
    {
        return $this->actingAs($user)->postJson('/api/admin/push', compact('kind', 'address'))->assertOk()->json('hash');
    }

    private function product(): Product
    {
        $product = Product::create(['category_id' => Category::firstOrCreate(['name' => 'ខ្សែក'], ['icon' => 'necklace'])->id, 'name' => 'ខ្សែក', 'cost' => 4, 'price' => 10, 'low_stock' => 3, 'images' => [], 'is_visible' => true]);
        $product->moveStock(50, 'in');

        return $product;
    }

    private function order(Product $product): Order
    {
        $key = (string) Str::uuid();
        $this->postJson('/api/shop/orders', ['request_key' => $key, 'name' => 'ភ្ញៀវសម្ងាត់', 'phone' => '012 345 678', 'area' => 'siem_reap', 'address' => 'ផ្លូវ 6', 'subtotal' => 10,
            'items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertCreated();

        return Order::firstWhere('request_key', $key);
    }

    /** What was sent since the last time: [address, what, priority]. */
    private function sent(): array
    {
        $all = Http::recorded()->map(fn ($pair) => $pair[0])->reject(fn (Request $r) => str_contains($r->url(), 'oauth2') || ($r['validate_only'] ?? false))->values();
        $new = $all->slice($this->read)->map(fn (Request $r) => isset($r['message'])
            ? [$r['message']['token'], $r['message']['data']['what'], $r['message']['android']['priority']] : [$r->url(), '', ''])->values()->all();
        $this->read = count($all);

        return $new;
    }

    public function test_the_key_of_firebase_goes_in_and_never_comes_out(): void
    {
        $this->actingAs(User::factory()->create());
        $connect = fn (array $files) => $this->postJson('/api/admin/settings/push', ['files' => $files]);
        [$google, $account] = $this->files();
        $connect([$google])->assertJsonValidationErrorFor('files');
        $connect([$account])->assertJsonValidationErrorFor('files');
        $connect(['no', '[]'])->assertJsonValidationErrorFor('files');
        $connect($this->files('com.other'))->assertJsonValidationErrorFor('files');
        $connect($this->files(project: 'muoy-2'))->assertJsonValidationErrorFor('files');
        $this->assertNull(Setting::find('push_firebase'));

        $this->assertSame(['project' => 'muoy-1', 'phones' => 0, 'browsers' => 0], $connect([$account, $google])->assertOk()->json());
        $saved = Setting::find('push_firebase')->value;
        $this->assertStringNotContainsString('PRIVATE', $saved);
        $this->assertStringNotContainsString('gserviceaccount', $saved);
        foreach (['/api/shop', '/api/admin/shop', '/api/admin/settings/push', '/api/admin/push'] as $url) {
            $body = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('PRIVATE', $body, $url);
            $this->assertStringNotContainsString('account"', $body, $url);
        }
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]))->getJson('/api/admin/push')->assertJsonPath('firebase.sender_id', '123');
        foreach ([['GET', ''], ['POST', ''], ['POST', '/test'], ['DELETE', '']] as [$method, $path]) {
            $this->json($method, '/api/admin/settings/push'.$path)->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson('/api/admin/push')->assertUnauthorized();
    }

    public function test_an_order_rings_everywhere_and_other_changes_only_reach_the_app(): void
    {
        $owner = $this->connect();
        $this->device($owner, 'phone');
        $this->device($owner, self::CHROME, 'web');
        $this->device($left = User::factory()->create(), 'old phone');
        $left->forceFill(['is_active' => false])->save();
        $product = $this->product();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->sent();

        $order = $this->order($product);
        $this->assertEqualsCanonicalizing([['phone', 'order', 'HIGH'], [self::CHROME, '', '']], $this->sent());
        $this->assertStringNotContainsString('ភ្ញៀវ', Http::recorded()->map(fn ($p) => $p[0]->body().json_encode($p[0]->data(), JSON_UNESCAPED_UNICODE))->join(' '));

        $this->actingAs($owner)->postJson('/api/admin/orders/seen', ['ids' => [$order->id]])->assertNoContent();
        $this->assertSame([['phone', 'news', 'NORMAL']], $this->sent());
        $this->getJson("/api/admin/orders/{$order->id}")->assertOk(); // seen already
        $this->getJson('/api/admin/orders/pulse')->assertOk();
        $this->assertSame([], $this->sent());
        $this->postJson("/api/admin/orders/{$order->id}/accept", ['payment_method' => 'cash'])->assertOk();
        $this->assertSame([['phone', 'news', 'NORMAL']], $this->sent()); // the order and its sale: one message
        $this->postJson('/api/admin/customers', ['name' => 'ដារ៉ា', 'phone' => '012 999 888'])->assertSuccessful();
        $this->assertSame([['phone', 'news', 'NORMAL']], $this->sent());
        $this->postJson('/api/admin/customers', [])->assertUnprocessable();
        $this->assertSame([], $this->sent());
        $this->postJson('/api/admin/settings/push/test')->assertJsonPath('sent', 1);
        $this->assertSame([['phone', 'test', 'HIGH']], $this->sent());
    }

    public function test_who_is_told_asks_seldom_and_asks_again_when_messages_fail(): void
    {
        $owner = $this->connect();
        $phone = $this->device($owner, 'phone');
        $pulse = fn (?string $hash) => $this->getJson('/api/admin/orders/pulse?push='.$hash)->assertOk()->collect()->only(['pushed', 'every'])->all();
        $this->assertEquals(['pushed' => false, 'every' => 30], $pulse(null));
        $this->assertTrue($pulse($phone)['pushed']);
        $this->assertGreaterThanOrEqual(300, $pulse($phone)['every']);
        $this->assertFalse($pulse('unknown')['pushed']);
        $this->assertTrue($this->getJson('/api/admin/orders/waiting?push='.$phone)->json('pushed'));

        $product = $this->product();
        $this->answers = ['phone' => 503];
        $this->order($product);
        $this->assertSame(1, PushDevice::count());
        $this->assertEquals(['pushed' => false, 'every' => 30], $pulse($phone));
        $this->answers = [];
        $this->order($product);
        $this->assertTrue($pulse($phone)['pushed']);
        $this->answers = ['phone' => 404]; // the app was removed
        $this->order($product);
        $this->assertSame(0, PushDevice::count());

        $this->travelTo(now()->setTime(23, 0));
        $this->assertGreaterThanOrEqual(300, $pulse(null)['every']); // at night also without being told

        $phone = $this->device($owner, 'phone');
        $other = User::factory()->create();
        $this->actingAs($other);
        $this->assertFalse($pulse($phone)['pushed']); // another person on this phone: registers again
        $this->deleteJson('/api/admin/push', ['address' => 'phone'])->assertNoContent();
        $this->assertSame(1, PushDevice::count());
        $this->device($other, 'phone');
        $this->deleteJson('/api/admin/push', ['address' => 'phone'])->assertNoContent();
        $this->assertSame(0, PushDevice::count());
    }

    public function test_browsers_get_a_signed_message_and_only_real_push_services_are_called(): void
    {
        $this->actingAs($owner = User::factory()->create());
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evil.com/fcm.googleapis.com/', 'https://fcm.googleapis.com.evil.com/x', 'https://a@evil.com/.push.services.mozilla.com/'] as $address) {
            $this->postJson('/api/admin/push', ['kind' => 'web', 'address' => $address])->assertUnprocessable();
        }
        $key = $this->getJson('/api/admin/push')->assertJsonPath('firebase', null)->json('web');
        $this->assertSame($key, $this->getJson('/api/admin/push')->json('web'));
        $this->assertSame(87, strlen($key)); // 65 bytes
        $this->device($owner, self::CHROME, 'web');

        for ($i = 0; $i < 12; $i++) { // the numbers of a signature are sometimes shorter than 32 bytes
            app(Push::class)->order();
            app(DeferredCallbackCollection::class)->invoke();
        }
        $calls = Http::recorded();
        $this->assertCount(12, $calls);
        $bytes = fn (string $text) => base64_decode(strtr($text, '-_', '+/'));
        $public = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$bytes($key)), 64, "\n").'-----END PUBLIC KEY-----';
        foreach ($calls as [$request]) {
            $this->assertSame('', $request->body());
            $this->assertSame(1, preg_match('/^vapid t=([\w-]+\.([\w-]+))\.([\w-]+), k=([\w-]+)$/', $request->header('Authorization')[0], $m));
            $this->assertSame($key, $m[4]);
            $this->assertSame('https://fcm.googleapis.com', json_decode($bytes($m[2]))->aud);
            $this->assertSame(64, strlen($signature = $bytes($m[3])));
            $der = '';
            foreach (str_split($signature, 32) as $number) {
                $number = ltrim($number, "\0");
                $number = ord($number[0]) > 127 ? "\0".$number : $number;
                $der .= "\x02".chr(strlen($number)).$number;
            }
            $this->assertSame(1, openssl_verify($m[1], "\x30".chr(strlen($der)).$der, $public, OPENSSL_ALGO_SHA256));
        }
    }

    public function test_without_firebase_everything_works_and_a_new_project_starts_anew(): void
    {
        $this->device($owner = User::factory()->create(), 'phone');
        $this->order($this->product());
        Http::assertNothingSent();
        $this->connect();
        $this->assertSame(0, PushDevice::count()); // addresses belong to a project
        $this->device($owner, 'phone');
        $this->deleteJson('/api/admin/settings/push')->assertOk()->assertJsonPath('project', null);
        $this->assertSame(0, PushDevice::count());
    }

    public function test_visitors_are_answered_by_the_cdn_without_waking_the_server(): void
    {
        $product = $this->product();
        foreach (['/', '/products', "/product/{$product->id}", '/admin', '/api/shop', '/api/shop/products?sort=new', "/api/shop/products/{$product->id}"] as $url) {
            $answer = $this->get($url)->assertOk();
            $this->assertStringContainsString('s-maxage=600', $answer->headers->get('Cache-Control'), $url);
            $this->assertSame([], $answer->headers->getCookies(), $url); // an answer with cookies is not kept
        }
        foreach (['/product/999', '/api/shop/products/999', '/api/shop/products?sort=wrong'] as $url) {
            $this->assertStringNotContainsString('s-maxage', (string) $this->getJson($url)->headers->get('Cache-Control'), $url);
        }
        $this->getJson('/api/admin/shop')->assertUnauthorized();
        $own = $this->actingAs(User::factory()->create())->getJson('/api/admin/shop')->assertOk();
        $this->assertStringNotContainsString('s-maxage', $own->headers->get('Cache-Control'));
        $this->assertNotEmpty($this->getJson('/api/me')->headers->getCookies()); // brings the key for sending
    }
}
