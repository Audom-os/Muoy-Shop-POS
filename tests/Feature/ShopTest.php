<?php

namespace Tests\Feature;

use App\Models\BankPayment;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Support\BankGroup;
use App\Support\FreePieces;
use App\Support\Khqr;
use App\Support\LiveStamp;
use App\Support\Photo;
use App\Support\TelegramBot;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attributes = [], int $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'ខ្សែក'], ['icon' => 'necklace']);
        $product = Product::create($attributes + [
            'category_id' => $category->id, 'name' => 'ខ្សែកប្រាក់', 'cost' => 4, 'price' => 10,
            'low_stock' => 3, 'images' => [], 'is_visible' => true, 'is_featured' => false,
        ]);
        if ($stock) {
            $product->moveStock($stock, 'in');
        }

        return $product;
    }

    /** The one that came with the shop. */
    private function promotion(): Promotion
    {
        return Promotion::query()->firstWhere('name', 'ទិញ 2 ថែម 1');
    }

    private function salePayload(Product $product, array $extra = [], int $qty = 2, float $price = 10): array
    {
        return $extra + [
            'items' => [['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $price]],
            'channel' => 'shop', 'payment_method' => 'cash', 'status' => 'paid',
        ];
    }

    private function signIn(): void
    {
        $this->actingAs(User::factory()->create());
    }

    public function test_visitors_can_browse_but_never_see_cost_or_stock_numbers(): void
    {
        $product = $this->product();

        foreach (['/api/shop/products', "/api/shop/products/{$product->id}"] as $url) {
            $response = $this->getJson($url)->assertOk()->assertSee('in_stock');
            $this->assertStringNotContainsString('"cost"', $response->content());
            $this->assertStringNotContainsString('"stock"', $response->content());
        }
        $this->getJson('/api/shop')->assertOk()->assertJsonPath('categories.0.products_count', 1);
    }

    public function test_open_pages_hear_about_anything_new_without_a_reload(): void
    {
        $product = $this->product();
        $this->getJson('/api/admin/orders/waiting')->assertUnauthorized();
        $shop = fn () => $this->getJson('/api/live')->assertOk()->json('shop');
        $response = $this->getJson('/api/live')->assertOk()->assertJsonCount(4);
        // The CDN may only keep an answer without cookies.
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('s-maxage=10', $response->headers->get('Cache-Control'));
        $this->get('/')->assertSee('<meta name="app-version" content="'.$response->json('app').'">', false);

        $before = $shop();
        $this->assertSame($before, $shop());
        $product->moveStock(-1, 'sale'); // within the same second
        $this->assertNotSame($before, $sold = $shop());
        Setting::updateOrCreate(['key' => 'phone'], ['value' => '012 000 111']);
        $this->assertNotSame($sold, $set = $shop());

        $this->signIn();
        $admin = fn () => $this->getJson('/api/admin/orders/waiting')->assertOk()->json('stamp');
        $before = $admin();
        $this->assertSame($before, $admin());
        Customer::create(['name' => 'ដារ៉ា', 'phone' => '012 345 678']);
        $this->assertNotSame($before, $admin());
        // The same is said to everybody, without what it is.
        $this->assertSame($admin(), $this->getJson('/api/live')->json('admin'));
        $orders = fn () => $this->getJson('/api/live')->json('orders');
        $before = $orders();
        $product->moveStock(-1, 'sale');
        $this->assertSame($before, $orders());
        $order = Order::create(['request_key' => (string) Str::uuid(), 'order_no' => 'ORD-00001', 'name' => 'ក', 'phone' => '012', 'area' => 'siem_reap', 'address' => 'ខ', 'payment' => 'khqr', 'subtotal' => 1, 'total' => 1]);
        $this->assertNotSame($before, $new = $orders());
        Order::markSeen([$order->id]); // the other devices stop ringing
        $this->assertNotSame($new, $orders());
        $set = $shop();
        Customer::create(['name' => 'សុខា', 'phone' => '012 345 679']);
        // A customer of the shop is nothing for the website.
        $this->assertSame($set, $shop());
    }

    public function test_hidden_products_are_not_on_the_website(): void
    {
        $product = $this->product(['is_visible' => false]);

        $this->getJson('/api/shop/products')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/shop/products/{$product->id}")->assertNotFound();
        $this->withoutVite()->get("/product/{$product->id}")->assertNotFound();
    }

    public function test_shared_product_links_carry_name_and_price(): void
    {
        $product = $this->product(['sale_price' => 7.5]);

        $this->withoutVite()->get("/product/{$product->id}")->assertOk()
            ->assertSee('og:title', false)->assertSee('ខ្សែកប្រាក់')->assertSee('$7.50');
    }

    public function test_price_sort_uses_the_discounted_price(): void
    {
        $this->product(['name' => 'A', 'price' => 10]);
        $this->product(['name' => 'B', 'price' => 20, 'sale_price' => 5]);

        $this->getJson('/api/shop/products?sort=price_asc')->assertJsonPath('data.0.name', 'B');
        $this->getJson('/api/shop/products?sale=1')->assertJsonCount(1, 'data');
    }

    public function test_colours_of_one_item_are_one_product_on_the_website(): void
    {
        $this->signIn();
        $other = $this->product(['name' => 'ផ្សេង', 'price' => 4]);
        $black = $this->product(['name' => 'មួក 1 – ខ្មៅ', 'variant' => 'ខ្មៅ', 'price' => 5]);
        $form = ['category_id' => $black->category_id, 'name' => 'មួក 1', 'cost' => 2, 'price' => 3, 'low_stock' => 1,
            'images' => [], 'is_visible' => true, 'is_featured' => false, 'colour_of' => $black->id];

        $this->postJson('/api/admin/products', $form)->assertJsonValidationErrorFor('variant');
        $red = $this->postJson('/api/admin/products', $form + ['variant' => 'ក្រហម'])->assertCreated()
            ->assertJsonPath('name', 'មួក 1 – ក្រហម')->json('id');

        // Red is newer but out of stock, so black stands for the item.
        $this->getJson('/api/shop/products')->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $black->id)->assertJsonPath('data.0.title', 'មួក 1')
            ->assertJsonPath('data.0.options_count', 2)->assertJsonPath('data.0.price_from', 3)
            ->assertJsonPath('data.1.options_count', 1)->assertJsonPath('data.1.price_from', null);
        $this->getJson('/api/shop/products?sort=price_asc')->assertJsonPath('data.0.id', $black->id);
        $this->getJson('/api/shop/products?sort=price_desc')->assertJsonPath('data.0.id', $other->id);
        $this->getJson('/api/shop/products?search='.urlencode('ក្រហម'))->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $red);

        $page = $this->getJson("/api/shop/products/{$red}")->assertJsonPath('product.variant', 'ក្រហម')
            ->assertJsonCount(1, 'related')->assertJsonPath('related.0.id', $other->id);
        $this->assertSame([$red, $black->id], $page->json('options.*.id'));
        $this->assertStringNotContainsString('"stock"', $page->content());

        // A new title reaches every colour; an old open form cannot damage the names.
        unset($form['colour_of']);
        $this->putJson("/api/admin/products/{$red}", $form)->assertJsonValidationErrorFor('variant');
        $this->putJson("/api/admin/products/{$red}", ['name' => 'មួក 2', 'variant' => 'ក្រហម', 'is_visible' => false] + $form)->assertOk();
        $this->assertSame('មួក 2 – ខ្មៅ', $black->refresh()->name);
        $this->getJson("/api/admin/products/{$black->id}")->assertJsonPath('title', 'មួក 2')->assertJsonCount(2, 'colours');

        // A hidden colour is no longer offered.
        $this->getJson("/api/shop/products/{$black->id}")->assertJsonCount(1, 'options');
        $this->getJson('/api/shop/products')->assertJsonPath('data.0.options_count', 1)->assertJsonPath('data.0.price_from', null);
    }

    public function test_colours_of_one_item_are_one_row_in_the_shops_own_list(): void
    {
        $plain = $this->product(['name' => 'ខ្សែក']);
        $gold = $this->product(['name' => 'ក្រវិល 2255 – មាស', 'variant' => 'មាស', 'sku' => 'G-1', 'is_visible' => false, 'cost' => 1], 0);
        $silver = $this->product(['name' => 'ក្រវិល 2255 – ប្រាក់', 'variant' => 'ប្រាក់', 'sku' => 'S-1'], 4);
        $silver->joinGroupOf($gold);
        $silver->save();
        $this->signIn();

        $this->getJson('/api/admin/products')->assertJsonPath('total', 3);
        $rows = $this->getJson('/api/admin/products?grouped=1')->assertOk()->assertJsonPath('total', 2)->json('data');
        $this->assertSame([$silver->id, $plain->id], array_column($rows, 'id'));
        $this->assertSame('ក្រវិល 2255', $rows[0]['title']);
        $this->assertSame([[$silver->id, 4, true], [$gold->id, 0, false]], array_map(fn ($c) => [$c['id'], $c['stock'], $c['is_visible']], $rows[0]['colours']));
        $this->assertSame([], $rows[1]['colours']);
        // A filter chooses the colour in front; the others still come along.
        $this->getJson('/api/admin/products?grouped=1&stock=out')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $gold->id)->assertJsonCount(2, 'data.0.colours');
        $this->getJson('/api/admin/products?grouped=1&search=G-1')->assertJsonPath('data.0.id', $gold->id);
        // The till: what can be handed over comes first, and a scanned code is still one colour.
        $silver->moveStock(-4, 'sale');
        $this->assertSame([$plain->id, $silver->id], array_column($this->getJson('/api/admin/products?grouped=1&first=stocked')->json('data'), 'id'));
        $gold->refresh()->moveStock(1, 'in');
        $this->assertSame([$gold->id, $plain->id], array_column($this->getJson('/api/admin/products?grouped=1&first=stocked')->json('data'), 'id'));
        $this->getJson('/api/admin/products?sku=g-1')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $gold->id);
        // The website does not count what is hidden.
        $this->getJson('/api/shop/products')->assertJsonPath('data.0.options_count', 1);

        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['products']]));
        $this->getJson('/api/admin/products?grouped=1')->assertOk()->assertDontSee('"cost"', false);
    }

    #[DataProvider('adminUrls')]
    public function test_management_needs_sign_in(string $method, string $url): void
    {
        $this->json($method, $url)->assertUnauthorized();
    }

    public static function adminUrls(): array
    {
        return [
            ['GET', '/api/admin/dashboard'], ['GET', '/api/admin/reports'], ['GET', '/api/admin/reports/product'], ['GET', '/api/admin/expenses'], ['POST', '/api/admin/expenses'], ['PUT', '/api/admin/expenses/1'], ['DELETE', '/api/admin/expenses/1'], ['GET', '/api/admin/products'], ['GET', '/api/admin/catalogue'],
            ['POST', '/api/admin/products'], ['GET', '/api/admin/sales'], ['POST', '/api/admin/sales'],
            ['GET', '/api/admin/customers'], ['PUT', '/api/admin/sales/1/payment-method'], ['POST', '/api/admin/uploads'], ['PUT', '/api/admin/settings'], ['PUT', '/api/account'], ['POST', '/api/account/telegram'], ['DELETE', '/api/account/telegram'], ['GET', '/api/admin/users'], ['POST', '/api/admin/users'],
            ['GET', '/api/admin/khqr'], ['GET', '/api/admin/khqr/payment'], ['GET', '/api/admin/orders'], ['GET', '/api/admin/orders/1'], ['GET', '/api/admin/orders/waiting'], ['GET', '/api/admin/orders/pulse'], ['POST', '/api/admin/orders/seen'], ['POST', '/api/admin/orders/1/accept'], ['POST', '/api/admin/orders/1/cancel'],
        ];
    }

    public function test_sign_in(): void
    {
        User::factory()->create(['email' => 'a@b.com', 'password' => 'secret-pass']);

        $this->postJson('/api/login', ['email' => 'a@b.com', 'password' => 'wrong'])->assertUnprocessable();
        $this->assertGuest();
        $this->postJson('/api/login', ['email' => 'a@b.com', 'password' => 'secret-pass'])
            ->assertOk()->assertJsonPath('user.email', 'a@b.com');
        $this->assertAuthenticated();
    }

    public function test_staff_can_sell_but_never_see_cost_or_owner_pages(): void
    {
        $product = $this->product();
        $this->actingAs(User::factory()->create(['role' => 'staff']));

        $sale = $this->postJson('/api/admin/sales', $this->salePayload($product))->assertCreated();
        $id = $sale->json('id');
        $customer = $this->postJson('/api/admin/customers', ['name' => 'ក'])->assertCreated()->json('id');
        foreach ([$sale, $this->getJson('/api/admin/products'), $this->getJson('/api/admin/sales'), $this->getJson("/api/admin/sales/{$id}"),
            $this->putJson("/api/admin/sales/{$id}/payment-method", ['payment_method' => 'aba']), $this->getJson('/api/admin/customers')] as $response) {
            $this->assertTrue($response->isSuccessful());
            $this->assertStringNotContainsString('cost', $response->content());
        }

        foreach ([['GET', 'dashboard'], ['GET', 'reports'], ['GET', 'reports/product'], ['GET', 'expenses'], ['POST', 'expenses'], ['GET', 'users'], ['POST', 'users'], ['PUT', 'settings'], ['POST', 'products'], ['GET', "products/{$product->id}"],
            ['PUT', "products/{$product->id}"], ['DELETE', "products/{$product->id}"], ['POST', "products/{$product->id}/stock"], ['GET', 'stock-movements'],
            ['GET', 'categories'], ['POST', 'uploads'], ['POST', "sales/{$id}/cancel"], ['DELETE', "customers/{$customer}"]] as [$method, $url]) {
            $this->json($method, "/api/admin/{$url}")->assertForbidden();
        }
    }

    public function test_owner_ticks_what_each_staff_account_may_do(): void
    {
        $product = $this->product(['cost' => 4]);
        $owner = User::factory()->create();
        $staff = User::factory()->create(['role' => 'staff']);
        $tick = function (array $permissions) use ($owner, $staff) {
            $this->actingAs($owner)->putJson("/api/admin/users/{$staff->id}", ['name' => 'ក', 'email' => $staff->email, 'role' => 'staff', 'is_active' => true, 'permissions' => $permissions])->assertOk();
            $this->actingAs($staff->refresh());
        };
        $range = 'from='.today()->toDateString().'&to='.today()->toDateString();
        $customer = $this->actingAs($staff)->postJson('/api/admin/customers', ['name' => 'ក'])->json('id');
        $sale = $this->postJson('/api/admin/sales', $this->salePayload($product))->json('id');
        // permission => requests it opens: method, address, data
        $doors = [
            'reports' => [['GET', 'dashboard'], ['GET', "reports?{$range}"], ['GET', "reports/product?{$range}&name=x"]],
            'expenses' => [['GET', "expenses?{$range}"], ['POST', 'expenses', ['amount' => 1, 'currency' => 'usd', 'spent_on' => today()->toDateString()]]],
            'products' => [['GET', "products/{$product->id}"], ['GET', 'categories']],
            'stock' => [['GET', 'stock-movements'], ['POST', "products/{$product->id}/stock", ['type' => 'in', 'quantity' => 1]]],
            'payment_edit' => [['PUT', "sales/{$sale}/payment-method", ['payment_method' => 'aba']]],
            'customers_edit' => [['PUT', "customers/{$customer}", ['name' => 'ខ']]],
            'settings' => [['PUT', 'settings', ['shop_name' => 'M', 'exchange_rate' => 4100]]],
            'sales_cancel' => [['POST', "sales/{$sale}/cancel"]],
            'customers_delete' => [['DELETE', "customers/{$customer}"]],
        ];
        $this->assertEqualsCanonicalizing(User::PERMISSIONS, [...array_keys($doors), 'cost']);
        foreach ($doors as $permission => $requests) {
            $tick(array_values(array_diff(User::PERMISSIONS, [$permission])));
            foreach ($requests as $r) {
                $this->json($r[0], "/api/admin/{$r[1]}", $r[2] ?? [])->assertForbidden();
            }
            $tick([$permission]);
            foreach ($requests as $r) {
                $answer = $this->json($r[0], "/api/admin/{$r[1]}", $r[2] ?? [])->assertSuccessful();
                $this->assertDoesNotMatchRegularExpression('/cost|profit/', $answer->content(), $r[1]);
            }
            $this->getJson('/api/admin/users')->assertForbidden();
        }

        // Products without cost: the cost stays as it was, and a new colour copies it.
        $tick(['products']);
        $form = ['category_id' => $product->category_id, 'name' => 'ក', 'variant' => 'ខ្មៅ', 'price' => 9, 'low_stock' => 1, 'images' => [], 'is_visible' => true, 'is_featured' => false, 'cost' => 1, 'stock' => 50];
        $this->putJson("/api/admin/products/{$product->id}", $form)->assertOk();
        $new = $this->postJson('/api/admin/products', ['variant' => 'ស', 'colour_of' => $product->id] + $form)->assertCreated()->json('id');
        $this->assertSame([4.0, 9.0], [$product->refresh()->cost, $product->price]);
        $this->assertSame([4.0, 0], [Product::find($new)->cost, Product::find($new)->stock]);

        $tick(['reports', 'cost']);
        $this->getJson('/api/admin/dashboard')->assertJsonStructure(['today' => ['profit']]);
        $this->getJson('/api/me')->assertJsonPath('user.permissions', ['reports', 'cost']);
        $this->actingAs($owner)->postJson('/api/admin/users', ['name' => 'គ', 'email' => 'c@d.com', 'password' => 'long-enough', 'role' => 'staff', 'is_active' => true, 'permissions' => ['users']])
            ->assertJsonValidationErrorFor('permissions.0');
    }

    public function test_owner_manages_accounts_but_not_their_own(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $form = ['name' => 'ដារ៉ា', 'email' => 'dara@muoyshop.com', 'password' => 'first-pass', 'role' => 'staff', 'is_active' => true];

        $this->postJson('/api/admin/users', ['password' => 'short'] + $form)->assertJsonValidationErrorFor('password');
        $id = $this->postJson('/api/admin/users', $form)->assertCreated()->assertJsonMissingPath('password')->json('id');
        $this->postJson('/api/admin/users', $form)->assertJsonValidationErrorFor('email');
        $this->getJson('/api/admin/users')->assertJsonCount(2);

        $staff = User::find($id);
        $token = $staff->remember_token;
        $this->putJson("/api/admin/users/{$id}", ['password' => '', 'name' => 'ដារ៉ា ២'] + $form)->assertOk();
        $this->assertTrue(Hash::check('first-pass', $staff->refresh()->password));
        $this->putJson("/api/admin/users/{$id}", ['password' => 'second-pass'] + $form)->assertOk();
        $this->assertTrue(Hash::check('second-pass', $staff->refresh()->password));
        $this->assertNotSame($token, $staff->remember_token);

        $this->putJson("/api/admin/users/{$owner->id}", ['role' => 'staff', 'email' => $owner->email] + $form)->assertUnprocessable();
        $this->deleteJson("/api/admin/users/{$owner->id}")->assertUnprocessable();
        $this->assertTrue($owner->refresh()->isOwner());

        $product = $this->product();
        $this->actingAs($staff)->postJson('/api/admin/sales', $this->salePayload($product))->assertCreated();
        $this->actingAs($owner)->deleteJson("/api/admin/users/{$id}")->assertUnprocessable();
        $fresh = $this->postJson('/api/admin/users', ['email' => 'x@muoyshop.com'] + $form)->json('id');
        $this->deleteJson("/api/admin/users/{$fresh}")->assertNoContent();
    }

    public function test_a_switched_off_account_stops_at_once(): void
    {
        $user = User::factory()->create(['email' => 'off@b.com', 'password' => 'secret-pass']);
        $login = ['email' => 'off@b.com', 'password' => 'secret-pass'];
        $this->postJson('/api/login', $login)->assertOk()->assertJsonPath('user.role', 'owner');

        User::whereKey($user->id)->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/sales')->assertUnauthorized();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user', null);
        $this->postJson('/api/login', $login)->assertUnprocessable();
    }

    public function test_a_sale_calculates_totals_and_takes_stock(): void
    {
        $this->signIn();
        $product = $this->product();

        $this->postJson('/api/admin/sales', $this->salePayload($product, [
            'discount' => 1.5, 'customer_name' => 'សុខា', 'customer_phone' => '012 345 678',
        ]))->assertCreated()
            ->assertJsonPath('invoice_no', 'INV-00001')
            ->assertJsonPath('total', 18.5)
            ->assertJsonPath('customer.name', 'សុខា');

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertEquals(8, Sale::first()->cost_total);
        $this->assertDatabaseHas('stock_movements', ['type' => 'sale', 'quantity' => -2, 'stock_after' => 8]);
    }

    public function test_pos_cash_in_dollars_and_riel(): void
    {
        $this->signIn();
        $product = $this->product();
        $url = '/api/admin/sales';

        // $20 total: $15 + 20,500 riel at 4,100 is exactly enough.
        $this->postJson($url, $this->salePayload($product, ['received_usd' => 15, 'received_khr' => 20500]))
            ->assertCreated()->assertJsonPath('received_khr', 20500)->assertJsonPath('exchange_rate', 4100);
        $this->postJson($url, $this->salePayload($product, ['received_usd' => 15, 'received_khr' => 20000]))
            ->assertJsonValidationErrorFor('received_usd');
        $this->postJson($url, $this->salePayload($product, ['received_usd' => 5, 'payment_method' => 'aba']))
            ->assertCreated()->assertJsonMissing(['received_usd' => 5]);
        $this->assertDatabaseCount('sales', 2);
    }

    public function test_a_sale_remembers_that_it_was_paid_in_riel(): void
    {
        $this->signIn();
        $product = $this->product([], 100);
        $url = '/api/admin/sales';
        $sell = fn (array $extra) => $this->postJson($url, $this->salePayload($product, $extra))->assertCreated();

        $id = $sell(['payment_method' => 'acleda', 'in_riel' => true])->assertJsonPath('in_riel', true)->assertJsonPath('exchange_rate', 4100)->json('id');
        $sell(['payment_method' => 'aba', 'in_riel' => false])->assertJsonPath('in_riel', false)->assertJsonPath('exchange_rate', null);
        // Cash: only when nothing but riel was handed over. A debt is not paid in anything yet.
        $sell(['received_khr' => 82000])->assertJsonPath('in_riel', true);
        $sell(['received_usd' => 15, 'received_khr' => 20500])->assertJsonPath('in_riel', false)->assertJsonPath('exchange_rate', 4100);
        $debt = $sell(['status' => 'unpaid', 'in_riel' => true])->assertJsonPath('in_riel', false)->json('id');

        // The invoice keeps the rate of its day.
        Setting::updateOrCreate(['key' => 'exchange_rate'], ['value' => '4000']);
        $this->getJson("{$url}/{$id}")->assertJsonPath('exchange_rate', 4100);
        $this->postJson("{$url}/{$debt}/pay", ['payment_method' => 'aba', 'in_riel' => true])->assertOk()->assertJsonPath('in_riel', true)->assertJsonPath('exchange_rate', 4000);

        // A wrong choice can be corrected without changing the bank.
        $this->putJson("{$url}/{$id}/payment-method", ['payment_method' => 'acleda', 'in_riel' => true])->assertOk()->assertJsonPath('exchange_rate', 4100);
        $this->putJson("{$url}/{$id}/payment-method", ['payment_method' => 'acleda', 'in_riel' => false])->assertOk()->assertJsonPath('in_riel', false)->assertJsonPath('total', 20);
    }

    public function test_a_sale_can_belong_to_a_customer_chosen_from_the_list(): void
    {
        $this->signIn();
        $product = $this->product();
        // Two people with the same name and no phone: only the id tells them apart.
        $this->postJson('/api/admin/customers', ['name' => 'សុខា'])->assertCreated();
        $id = $this->postJson('/api/admin/customers', ['name' => 'សុខា'])->json('id');

        $this->postJson('/api/admin/sales', $this->salePayload($product, ['customer_id' => $id, 'status' => 'unpaid']))
            ->assertCreated()->assertJsonPath('customer.id', $id);
        $this->postJson('/api/admin/sales', $this->salePayload($product, ['customer_id' => 999]))->assertJsonValidationErrorFor('customer_id');
        $this->getJson('/api/admin/customers')->assertJsonPath('total', 2)->assertJsonPath('data.0.owed', 20);
    }

    public function test_riel_rounding_is_not_a_shortage(): void
    {
        $this->signIn();

        // $5.50 is 22,550 riel, which the till may round to 22,500.
        $this->postJson('/api/admin/sales', $this->salePayload($this->product(), ['received_khr' => 22500], 1, 5.5))->assertCreated();
        $this->postJson('/api/admin/sales', $this->salePayload($this->product(), ['received_khr' => 22400], 1, 5.5))->assertUnprocessable();
    }

    public function test_report_splits_money_by_cash_and_bank(): void
    {
        $this->signIn();
        $product = $this->product([], 100);
        $sell = fn (int $qty, array $extra) => $this->postJson('/api/admin/sales', $this->salePayload($product, $extra, $qty));

        $sell(1, ['payment_method' => 'cash'])->assertCreated();
        $sell(2, ['payment_method' => 'aba'])->assertCreated();
        $sell(3, ['payment_method' => 'aba'])->assertCreated();
        $sell(4, ['payment_method' => 'acleda'])->assertCreated();
        $sell(5, ['payment_method' => 'cod', 'status' => 'unpaid'])->assertCreated();
        $cancelled = $sell(6, ['payment_method' => 'aba'])->json('id');
        $this->postJson("/api/admin/sales/{$cancelled}/cancel")->assertOk();

        $day = today()->format('Y-m-d');
        $this->getJson("/api/admin/reports?from={$day}&to={$day}")->assertOk()
            ->assertJsonPath('totals.revenue', 150)
            ->assertJsonPath('payments.cash', ['orders' => 1, 'revenue' => 10])
            ->assertJsonPath('payments.aba', ['orders' => 2, 'revenue' => 50])
            ->assertJsonPath('payments.acleda', ['orders' => 1, 'revenue' => 40])
            ->assertJsonPath('payments.unpaid', ['orders' => 1, 'revenue' => 50])
            ->assertJsonPath('payments.other.orders', 0)
            ->assertJsonPath('daily.0.cash', 10)->assertJsonPath('daily.0.aba', 50)->assertJsonPath('daily.0.acleda', 40)
            ->assertJsonPath('daily.0.unpaid', 50);
    }

    public function test_report_ranks_the_best_items_and_categories_by_money_or_pieces(): void
    {
        $this->signIn();
        $ring = $this->product(['name' => 'ចិញ្ចៀន', 'cost' => 4, 'category_id' => Category::create(['name' => 'ចិញ្ចៀន', 'icon' => 'ring'])->id, 'images' => ['/uploads/products/r.jpg']]);
        $hats = Category::create(['name' => 'មួក', 'icon' => 'hat'])->id;
        $hat = $this->product(['name' => 'មួក ក', 'cost' => 1, 'category_id' => $hats]);
        $cap = $this->product(['name' => 'មួក ខ', 'cost' => 1, 'category_id' => $hats]);
        foreach ([[$ring, 2, 10], [$hat, 5, 2], [$cap, 1, 3]] as [$product, $pieces, $price]) {
            $this->postJson('/api/admin/sales', $this->salePayload($product, [], $pieces, $price))->assertCreated();
        }
        $url = '/api/admin/reports?from='.today()->toDateString().'&to='.today()->toDateString();

        $byMoney = $this->getJson($url)->assertOk()->assertJsonPath('products.0.image', '/uploads/products/r.jpg')
            ->assertJsonPath('categories.0', ['qty' => 2, 'revenue' => 20, 'profit' => 12, 'name' => 'ចិញ្ចៀន']);
        $this->assertSame(['ចិញ្ចៀន', 'មួក ក', 'មួក ខ'], $byMoney->json('products.*.name'));
        $byPieces = $this->getJson($url.'&by=qty')->assertOk()->assertJsonPath('categories.0', ['qty' => 6, 'revenue' => 13, 'profit' => 7, 'name' => 'មួក']);
        $this->assertSame(['មួក ក', 'ចិញ្ចៀន', 'មួក ខ'], $byPieces->json('products.*.name'));
        $this->getJson($url.'&by=name')->assertUnprocessable();

        // Sold goods stay in the report when the product is deleted.
        $hat->delete();
        $this->assertEqualsCanonicalizing(['ចិញ្ចៀន', 'មួក', 'ទំនិញដែលបានលុប'], $this->getJson($url)->json('categories.*.name'));
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['reports']]));
        $this->assertStringNotContainsString('profit', $this->getJson($url)->assertOk()->content());
    }

    public function test_a_best_seller_opens_the_invoices_it_was_sold_on(): void
    {
        $this->signIn();
        [$ring, $hat] = [$this->product(['name' => 'ចិញ្ចៀន']), $this->product(['name' => 'មួក'])];
        $sell = fn (Product $product, array $extra = [], int $qty = 2) => $this->postJson('/api/admin/sales', $this->salePayload($product, $extra, $qty))->assertCreated()->json();
        $first = $sell($ring, ['customer_name' => 'ដារ៉ា']);
        $sell($hat);
        // Two products of one name are one line in the report, and one invoice here.
        $second = $sell($ring, ['items' => [['product_id' => $ring->id, 'quantity' => 1, 'unit_price' => 10], ['product_id' => $this->product(['name' => 'ចិញ្ចៀន'])->id, 'quantity' => 2, 'unit_price' => 8]]]);
        $cancelled = $sell($ring);
        $this->postJson("/api/admin/sales/{$cancelled['id']}/cancel")->assertOk();
        $sell($ring, ['sold_on' => today()->subDays(3)->toDateString()], 1);

        $url = '/api/admin/reports/product?'.http_build_query(['from' => today()->toDateString(), 'to' => today()->toDateString(), 'name' => 'ចិញ្ចៀន']);
        $answer = $this->getJson($url)->assertOk()->assertJsonPath('qty', 5)->assertJsonPath('revenue', 46)
            ->assertJsonPath('sales.0.qty', 3)->assertJsonPath('sales.0.revenue', 26)->assertJsonPath('sales.1.customer.name', 'ដារ៉ា');
        $this->assertSame([$second['invoice_no'], $first['invoice_no']], $answer->json('sales.*.invoice_no'));
    }

    public function test_expenses_come_off_the_income_at_once(): void
    {
        $this->signIn();
        $today = today()->toDateString();
        $this->postJson('/api/admin/sales', $this->salePayload($this->product()))->assertCreated(); // $20, cost $8
        $spend = fn (array $extra) => $this->postJson('/api/admin/expenses', $extra + ['currency' => 'usd', 'spent_on' => $today]);

        $power = $spend(['amount' => 5.5, 'note' => 'ថ្លៃភ្លើង'])->assertCreated()->json('id');
        $ice = $spend(['amount' => 4100, 'currency' => 'khr'])->assertCreated()->assertJsonPath('amount', 1)->assertJsonPath('riel', 4100)->json('id');
        $spend(['amount' => 30, 'note' => 'ឈ្នួល', 'spent_on' => today()->subDay()->toDateString()])->assertCreated();
        foreach ([['amount' => 0], ['amount' => -5], ['amount' => 10.5, 'currency' => 'khr'], ['amount' => 5, 'currency' => 'eur'], ['amount' => 5, 'spent_on' => today()->addDay()->toDateString()], []] as $wrong) {
            $spend($wrong)->assertUnprocessable();
        }

        $url = "/api/admin/reports?from={$today}&to={$today}";
        $this->getJson($url)->assertOk()->assertJsonPath('totals.revenue', 20)->assertJsonPath('totals.expenses', 6.5)->assertJsonPath('totals.left', 13.5)->assertJsonPath('totals.profit', 12)
            ->assertJsonPath('daily.0.expenses', 6.5)->assertJsonCount(2, 'expenses')->assertJsonPath('expenses.1.note', 'ថ្លៃភ្លើង');
        $this->getJson('/api/admin/dashboard')->assertJsonPath('today.left', 13.5);
        $this->getJson('/api/admin/expenses?from='.today()->subDay()->toDateString()."&to={$today}")->assertJsonPath('sum', 36.5)->assertJsonPath('total', 3)->assertJsonPath('data.0.id', $ice);

        // A new rate does not change what was spent before.
        Setting::updateOrCreate(['key' => 'exchange_rate'], ['value' => '4000']);
        $this->putJson("/api/admin/expenses/{$ice}", ['amount' => 4100, 'currency' => 'khr', 'spent_on' => $today, 'note' => 'ទឹកកក'])->assertOk()->assertJsonPath('amount', 1)->assertJsonPath('note', 'ទឹកកក');
        $this->putJson("/api/admin/expenses/{$ice}", ['amount' => 8000, 'currency' => 'khr', 'spent_on' => $today])->assertOk()->assertJsonPath('amount', 2);
        $this->deleteJson("/api/admin/expenses/{$power}")->assertNoContent();
        $this->getJson($url)->assertJsonPath('totals.left', 18);

        $file = $this->get("/api/admin/reports/export?from={$today}&to={$today}")->assertOk()->baseResponse->getFile()->getPathname();
        $book = IOFactory::load($file);
        unlink($file);
        $this->assertSame('ចំណាយ', $book->getSheetNames()[5]);
        $this->assertEquals([8000, 2], array_slice($book->getSheetByName('ចំណាយ')->toArray(null, true, false)[5], 2, 2));
        $this->assertEquals([20, 2, 18], array_slice($book->getSheetByName('ប្រចាំថ្ងៃ')->toArray(null, true, false)[5], 6));
        $summary = collect($book->getSheetByName('សង្ខេប')->toArray(null, true, false));
        $this->assertEquals(18, $summary->firstWhere(1, 'នៅសល់ (ចំណូល ដក ចំណាយ)')[3]);
        $this->assertSame(2, Expense::count());
    }

    public function test_report_downloads_as_excel(): void
    {
        $this->signIn();
        $product = $this->product(['name' => '=1+1', 'cost' => 4]);
        $this->postJson('/api/admin/sales', $this->salePayload($product, ['payment_method' => 'aba', 'customer_name' => '=2+2', 'customer_phone' => '012345678', 'discount' => 1]));
        $this->postJson('/api/admin/sales', $this->salePayload($product, ['status' => 'unpaid', 'customer_name' => 'ខ'], 1));
        $cancelled = $this->postJson('/api/admin/sales', $this->salePayload($product))->json('id');
        $this->postJson("/api/admin/sales/{$cancelled}/cancel")->assertOk();
        $url = '/api/admin/reports/export?from='.today()->subDays(3)->toDateString().'&to='.today()->toDateString();
        $open = function () use ($url) {
            $file = $this->get($url)->assertOk()->assertDownload('muoy-shop-report-'.today()->subDays(3)->toDateString().'_'.today()->toDateString().'.xlsx')->baseResponse->getFile()->getPathname();
            $book = IOFactory::load($file);
            unlink($file);

            return $book;
        };

        $book = $open();
        $this->assertSame(['សង្ខេប', 'ប្រចាំថ្ងៃ', 'វិក្កយបត្រ', 'ទំនិញលក់ដាច់', 'ប្រភេទលក់ដាច់'], $book->getSheetNames());
        $rows = fn ($name) => $book->getSheetByName($name)->toArray(null, true, false);
        $invoices = $rows('វិក្កយបត្រ');
        $this->assertCount(8, $invoices); // heading, two invoices, total: the cancelled one is left out
        $this->assertSame(['=2+2', '012345678'], [$invoices[5][2], $invoices[5][3]]);
        $this->assertEquals([3, 30, 1, 29, 12, 17], array_slice($invoices[7], 8));
        $this->assertEquals([2, 0, 19, 0, 10, 29], array_slice($rows('ប្រចាំថ្ងៃ')[6], 1));
        $this->assertEquals([1, '=1+1', 3, 30, 12, 18], $rows('ទំនិញលក់ដាច់')[5]);
        $this->assertEquals([1, $product->category->name, 3, 30, 12, 18], $rows('ប្រភេទលក់ដាច់')[5]);
        $this->assertStringContainsString('29', json_encode($rows('សង្ខេប')));

        // Without the cost permission there is no cost or profit anywhere in the file.
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['reports']]));
        $book = $open();
        foreach ($book->getAllSheets() as $sheet) {
            $text = json_encode($sheet->toArray(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('ចំណេញ', $text);
            $this->assertStringNotContainsString('ថ្លៃដើម', $text);
        }
        $this->actingAs(User::factory()->create(['role' => 'staff']))->getJson($url)->assertForbidden();
    }

    public function test_paid_sales_must_say_how_the_money_came_in(): void
    {
        $this->signIn();
        $product = $this->product();

        foreach (['cod', 'khqr'] as $method) {
            $this->postJson('/api/admin/sales', $this->salePayload($product, ['payment_method' => $method]))
                ->assertJsonValidationErrorFor('payment_method');
        }
    }

    public function test_payment_method_of_a_paid_sale_can_be_corrected(): void
    {
        $this->signIn();
        $product = $this->product();
        $id = $this->postJson('/api/admin/sales', $this->salePayload($product, ['received_usd' => 50]))->json('id');
        $url = "/api/admin/sales/{$id}/payment-method";

        $this->putJson($url, ['payment_method' => 'cash'])->assertOk()->assertJsonPath('received_usd', 50);
        $this->putJson($url, ['payment_method' => 'cod'])->assertJsonValidationErrorFor('payment_method');
        $this->putJson($url, ['payment_method' => 'acleda'])->assertOk()
            ->assertJsonPath('payment_method', 'acleda')->assertJsonPath('received_usd', null)
            ->assertJsonPath('total', 20)->assertJsonPath('status', 'paid');

        $day = today()->format('Y-m-d');
        $this->getJson("/api/admin/reports?from={$day}&to={$day}")
            ->assertJsonPath('payments.cash.revenue', 0)->assertJsonPath('payments.acleda.revenue', 20);
        $this->assertSame(8, $product->fresh()->stock);

        $this->postJson("/api/admin/sales/{$id}/cancel")->assertOk();
        $this->putJson($url, ['payment_method' => 'aba'])->assertUnprocessable();
        $debt = $this->postJson('/api/admin/sales', $this->salePayload($product, ['status' => 'unpaid']))->json('id');
        $this->putJson("/api/admin/sales/{$debt}/payment-method", ['payment_method' => 'aba'])->assertUnprocessable();
    }

    public function test_barcode_lookup_is_exact(): void
    {
        $this->signIn();
        $this->product(['name' => 'A', 'sku' => 'AB1']);
        $this->product(['name' => 'B', 'sku' => 'AB12']);

        $this->getJson('/api/admin/products?sku=ab1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'A');
    }

    public function test_overselling_saves_nothing(): void
    {
        $this->signIn();
        $ok = $this->product();
        $short = $this->product(['name' => 'ខ្វះ'], 1);
        $payload = $this->salePayload($ok);
        $payload['items'][] = ['product_id' => $short->id, 'quantity' => 2, 'unit_price' => 10];

        $this->postJson('/api/admin/sales', $payload)->assertUnprocessable()
            ->assertJsonPath('message', '«ខ្វះ» នៅសល់តែ 1 ក្នុងស្តុក');

        $this->assertSame(10, $ok->fresh()->stock);
        $this->assertSame(1, $short->fresh()->stock);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_pos_can_sell_below_zero_and_stock_recovers(): void
    {
        $this->signIn();
        $product = $this->product(stock: 1);
        $sell = fn (int $qty) => $this->postJson('/api/admin/sales', $this->salePayload($product, ['below_zero' => true], $qty))->assertCreated()->json('id');

        $id = $sell(3);
        $this->assertSame(-2, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['type' => 'sale', 'quantity' => -3, 'stock_after' => -2]);
        $sell(4);
        $this->getJson('/api/admin/products?stock=out')->assertJsonPath('total', 1)->assertJsonPath('data.0.stock', -6);
        $this->getJson("/api/shop/products/{$product->id}")->assertJsonPath('product.in_stock', false);

        // Part of the missing goods coming back must work even while the count is still below zero.
        $this->postJson("/api/admin/sales/{$id}/cancel")->assertOk();
        $this->postJson("/api/admin/products/{$product->id}/stock", ['type' => 'in', 'quantity' => 1])->assertOk()->assertJsonPath('stock', -2);
        $this->postJson("/api/admin/products/{$product->id}/stock", ['type' => 'adjust', 'quantity' => 5])->assertOk()->assertJsonPath('stock', 5);
    }

    public function test_a_sale_made_without_internet_is_written_once_at_its_own_time(): void
    {
        $this->signIn();
        [$kept, $deleted] = [$this->product(stock: 5), $this->product(['name' => 'ចិញ្ចៀន'], 5)];
        $customer = Customer::create(['name' => 'Dara', 'phone' => '012000111']);
        $sale = [
            'client_key' => (string) Str::uuid(), 'offline_no' => 'T0101-153045', 'ago' => 7200, 'exchange_rate' => 4000,
            'items' => [
                ['product_id' => $kept->id, 'name' => 'ខ្សែកប្រាក់', 'quantity' => 2, 'unit_price' => 10],
                ['product_id' => $deleted->id, 'name' => 'ចិញ្ចៀន', 'quantity' => 1, 'unit_price' => 5],
            ],
            'customer_id' => $customer->id, 'customer_name' => 'Dara', 'customer_phone' => '012000111',
            'channel' => 'shop', 'payment_method' => 'cash', 'status' => 'paid', 'below_zero' => true,
            'received_usd' => 0, 'received_khr' => 100000,
        ];
        // Meanwhile the shop changed things: none of it may stop a sale that has already happened.
        $deleted->delete();
        $customer->delete();
        Setting::updateOrCreate(['key' => 'exchange_rate'], ['value' => '3900']);

        $this->travelTo('2026-12-31 18:00:00');
        $first = $this->postJson('/api/admin/sales', $sale)->assertCreated()
            ->assertJsonPath('total', 25)->assertJsonPath('exchange_rate', 4000)->assertJsonPath('in_riel', true)
            ->assertJsonPath('items.1.product_id', null)->assertJsonPath('items.1.product_name', 'ចិញ្ចៀន')
            ->assertJsonPath('customer.name', 'Dara')->assertJsonPath("stocks.{$kept->id}", 3);
        $this->assertSame('2026-12-31 16:00:00', Sale::sole()->sold_at->format('Y-m-d H:i:s'));

        // The answer got lost and it is sent again.
        $this->postJson('/api/admin/sales', ['ago' => 7300] + $sale)->assertCreated()->assertJsonPath('id', $first->json('id'));
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame(3, $kept->fresh()->stock);
        $this->getJson('/api/admin/sales?search=T0101-1530')->assertJsonPath('total', 1);

        // Any other sale still needs products that exist.
        unset($sale['client_key']);
        $this->postJson('/api/admin/sales', $sale)->assertJsonValidationErrors(['items.1.product_id', 'customer_id']);
    }

    public function test_a_late_sale_only_takes_money_that_came_in_around_it(): void
    {
        $this->signIn();
        $product = $this->product();
        $money = fn (int $trx, $at) => BankPayment::create(['trx_id' => $trx, 'currency' => 'USD', 'amount' => 2000, 'payer' => 'A', 'paid_at' => $at]);
        $now = $money(1, now()->subMinute());
        $sale = fn (array $extra) => $this->postJson('/api/admin/sales', $this->salePayload($product, $extra + ['payment_method' => 'aba', 'client_key' => (string) Str::uuid(), 'ago' => 7200]));

        $sale([])->assertCreated()->assertJsonPath('bank_payment', null);
        $then = $money(2, now()->subSeconds(7260));
        $sale([])->assertCreated()->assertJsonPath('bank_payment.id', $then->id);
        // Used for another sale by now: the goods are gone all the same.
        $sale(['bank_payment_id' => $then->id])->assertCreated()->assertJsonPath('bank_payment', null);
        $this->assertNull($now->fresh()->sale_id);
    }

    public function test_the_pos_keeps_a_copy_of_the_catalogue_and_asks_for_what_changed(): void
    {
        $this->travelTo('2026-12-31 10:00:00');
        $a = $this->product(['sku' => 'A1', 'images' => ['/uploads/products/a.jpg', '/uploads/products/b.jpg']]);
        $b = $this->product(['sku' => 'B1', 'sale_price' => 8]);
        Customer::create(['name' => 'Dara', 'phone' => '012000111', 'discount' => 5]);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]));

        $all = $this->getJson('/api/admin/catalogue')->assertOk()->assertJsonCount(2, 'products')->assertJsonPath('count', 2)
            ->assertJsonPath('products.0.image', '/uploads/products/a.jpg')->assertJsonPath('products.1.sale_price', 8)
            ->assertJsonPath('customers.0.discount', 5)->assertJsonPath('customers.0.owed', 0)->assertJsonCount(1, 'promotions');
        $this->assertStringNotContainsString('cost', $all->getContent());

        $this->travelTo('2026-12-31 11:00:00');
        $this->postJson('/api/admin/sales', $this->salePayload($b))->assertCreated();
        $ask = function () use (&$all) {
            return $this->getJson('/api/admin/catalogue?'.http_build_query(['since' => $all['at'], 'customers' => $all['customers_mark']]))->assertOk();
        };
        $ask()->assertJsonCount(2, 'products'); // the first look was less than a minute after both were made
        $this->travelTo('2026-12-31 12:00:00');
        $all = $ask();
        $b->fresh()->update(['price' => 12]);
        $ask()->assertJsonCount(1, 'products')->assertJsonPath('products.0.price', 12)->assertJsonPath('products.0.stock', 8)->assertJsonPath('customers', null);
        $a->delete();
        $ask()->assertJsonPath('count', 1);
    }

    public function test_the_shops_pages_open_without_internet(): void
    {
        $script = $this->get('/sw.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
        $this->assertStringContainsString('const VERSION = "'.LiveStamp::app().'"', $script->getContent());
        $this->assertStringContainsString('/images/logo-full.png', $script->getContent());
        $this->assertStringNotContainsString('MapPin-', $script->getContent());
        $this->assertEmpty($script->headers->getCookies());
    }

    public function test_invoice_numbers_follow_each_other_when_the_database_skips_ids(): void
    {
        $product = $this->product();
        $this->signIn();
        $this->postJson('/api/admin/sales', $this->salePayload($product, [], 1))->assertJsonPath('invoice_no', 'INV-00001');
        // What TiDB does now and then, and the invoice it left behind.
        Sale::forceCreate(['id' => 8028, 'invoice_no' => 'INV-00002'] + Sale::first()->only(['channel', 'payment_method', 'status', 'subtotal', 'total', 'cost_total', 'sold_at']));
        $this->postJson('/api/admin/sales', $this->salePayload($product, [], 1))->assertJsonPath('id', 8029)->assertJsonPath('invoice_no', 'INV-00003');
    }

    public function test_discount_cannot_exceed_subtotal(): void
    {
        $this->signIn();

        $this->postJson('/api/admin/sales', $this->salePayload($this->product(), ['discount' => 21]))
            ->assertJsonValidationErrorFor('discount');
    }

    public function test_a_sale_keeps_what_came_off_each_item(): void
    {
        $this->signIn();
        $product = $this->product();
        $send = fn (float $item, float $all) => $this->postJson('/api/admin/sales', ['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'discount' => $item]], 'discount' => $all] + $this->salePayload($product));

        $send(1.5, 2.5)->assertCreated()->assertJsonPath('items.0.line_total', 10)->assertJsonPath('items.0.discount', 1.5)->assertJsonPath('discount', 2.5)->assertJsonPath('total', 7.5);
        $this->getJson('/api/admin/reports?from='.today()->toDateString().'&to='.today()->toDateString())->assertJsonPath('totals.discount', 2.5)->assertJsonPath('products.0.revenue', 8.5);

        // More than the item costs, or more than the discount of the sale it is part of.
        $send(11, 11)->assertJsonValidationErrorFor('discount');
        $send(2, 1)->assertJsonValidationErrorFor('discount');
        $this->assertSame(1, Sale::count());
    }

    public function test_cancel_returns_stock_once_and_leaves_reports(): void
    {
        $this->signIn();
        $product = $this->product();
        $id = $this->postJson('/api/admin/sales', $this->salePayload($product))->json('id');
        $this->getJson('/api/admin/dashboard')->assertJsonPath('today.revenue', 20)->assertJsonPath('today.profit', 12);

        $this->postJson("/api/admin/sales/{$id}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson("/api/admin/sales/{$id}/cancel")->assertUnprocessable();

        $this->assertSame(10, $product->fresh()->stock);
        $this->getJson('/api/admin/dashboard')->assertJsonPath('today.revenue', 0);
    }

    public function test_unpaid_sale_can_be_paid_later(): void
    {
        $this->signIn();
        $id = $this->postJson('/api/admin/sales', $this->salePayload($this->product(), ['status' => 'unpaid']))->json('id');
        $this->getJson('/api/admin/dashboard')->assertJsonPath('owed', 20);

        $this->postJson("/api/admin/sales/{$id}/pay", ['payment_method' => 'acleda'])->assertOk()->assertJsonPath('status', 'paid');
        $this->getJson('/api/admin/dashboard')->assertJsonPath('owed', 0);
    }

    public function test_backdated_sale_lands_on_its_day_in_the_report(): void
    {
        $this->signIn();
        $day = today()->subDays(5)->format('Y-m-d');
        $this->postJson('/api/admin/sales', $this->salePayload($this->product(), ['sold_on' => $day]))->assertCreated();

        $this->getJson("/api/admin/reports?from={$day}&to={$day}")->assertOk()
            ->assertJsonPath('totals.orders', 1)->assertJsonPath('daily.0.revenue', 20)
            ->assertJsonPath('products.0.name', 'ខ្សែកប្រាក់');
        $this->getJson('/api/admin/dashboard')->assertJsonPath('today.orders', 0)->assertJsonPath('yesterday.orders', 0);
        $this->postJson('/api/admin/sales', $this->salePayload($this->product(), ['sold_on' => today()->subDay()->format('Y-m-d')]))->assertCreated();
        $this->getJson('/api/admin/dashboard')->assertJsonPath('today.orders', 0)->assertJsonPath('yesterday.revenue', 20);
    }

    public function test_product_create_update_and_stock_changes(): void
    {
        $this->signIn();
        $category = Category::create(['name' => 'ចិញ្ចៀន', 'icon' => 'ring']);
        $form = ['category_id' => $category->id, 'name' => 'ចិញ្ចៀន', 'cost' => 2, 'price' => 6, 'sale_price' => null,
            'low_stock' => 3, 'images' => [], 'is_visible' => true, 'is_featured' => false];

        $made = $this->postJson('/api/admin/products', $form + ['stock' => 5, 'colours' => []])->assertCreated()->assertJsonPath('stock', 5);
        $id = $made->json('id');
        $made->assertJsonPath('sku', sprintf('MS%04d', $id));

        $this->putJson("/api/admin/products/{$id}", ['sale_price' => 9] + $form)->assertJsonValidationErrorFor('sale_price');
        $this->putJson("/api/admin/products/{$id}", ['price' => 7, 'stock' => 999] + $form)->assertOk()->assertJsonPath('stock', 5);
        $this->postJson("/api/admin/products/{$id}/stock", ['type' => 'in', 'quantity' => 4])->assertJsonPath('stock', 9);
        $this->postJson("/api/admin/products/{$id}/stock", ['type' => 'adjust', 'quantity' => 7])->assertJsonPath('stock', 7);
        $this->deleteJson("/api/admin/categories/{$category->id}")->assertUnprocessable();
    }

    public function test_the_shop_makes_its_own_promotions_and_chooses_the_items(): void
    {
        $this->signIn();
        $white = $this->product(['name' => 'មួក – ស', 'variant' => 'ស']);
        $black = $this->product(['name' => 'មួក – ខ្មៅ', 'variant' => 'ខ្មៅ']);
        $black->joinGroupOf($white);
        $black->save();
        $other = $this->product(['category_id' => Category::create(['name' => 'ផ្សេង', 'icon' => 'other'])->id]);
        $on = fn () => array_map(fn ($p) => $p->fresh()->promotion_id, [$white, $black, $other]);
        $first = $this->promotion();
        $form = ['name' => 'ចូលឆ្នាំ', 'type' => 'percent', 'buy' => 3, 'free' => 1, 'percent_off' => 15, 'is_active' => true];

        $this->postJson('/api/admin/promotions', ['percent_off' => 100] + $form)->assertJsonValidationErrors('percent_off');
        $this->postJson('/api/admin/promotions', ['type' => 'free', 'free' => null] + $form)->assertJsonValidationErrors('free');
        $sale = $this->postJson('/api/admin/promotions', $form)->assertCreated()->assertJsonPath('buy', null)->assertJsonPath('percent_off', 15)->json('id');
        $this->postJson('/api/admin/promotions', $form)->assertJsonValidationErrors('name');

        $this->putJson("/api/admin/products/{$black->id}/promotion", ['promotion_id' => $sale])->assertOk()->assertJsonPath('promotion.name', 'ចូលឆ្នាំ')->assertJsonPath('selling_price', 8.5);
        $this->assertSame([$sale, $sale, null], $on());
        $this->assertSame('មួក – ស', $white->fresh()->name);
        // All at once leaves the items of another promotion alone.
        $this->putJson("/api/admin/promotions/{$first->id}/products", ['on' => true])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame([$sale, $sale, $first->id], $on());
        $this->putJson("/api/admin/promotions/{$first->id}/products", ['on' => false, 'category_id' => $white->category_id])->assertJsonPath('changed', 0);
        $this->assertSame([2, 1], $this->getJson('/api/admin/promotions')->json('*.products_count'));
        $this->assertSame([[2, 0, 2], [1, 1, 0]], array_map(fn ($c) => [$c['total'], $c['on'], $c['elsewhere']], $this->getJson("/api/admin/promotions/{$first->id}/categories")->assertOk()->json()));
        $this->getJson("/api/admin/products?promotion={$sale}")->assertJsonCount(2, 'data')->assertJsonPath('data.0.selling_price', 8.5);

        // A lower sale price wins; switched off, the price is as before.
        $this->getJson('/api/shop/products?sort=price_asc')->assertJsonPath('data.0.price_from', null)->assertJsonPath('data.0.sale_price', 8.5)->assertJsonPath('data.0.promo.name', 'ចូលឆ្នាំ');
        $white->update(['sale_price' => 7]);
        $this->getJson('/api/shop/products?sort=price_asc')->assertJsonPath('data.0.price_from', 7);
        $this->postJson('/api/shop/orders', $this->orderPayload($black, ['subtotal' => 17]))->assertCreated()->assertJsonPath('items.0.unit_price', 8.5);
        $this->putJson("/api/admin/promotions/{$sale}", ['is_active' => false] + $form)->assertOk();
        $this->getJson("/api/shop/products/{$black->id}")->assertJsonPath('product.promo', null)->assertJsonPath('product.sale_price', null);
        $this->getJson('/api/shop/products?sale=1')->assertJsonCount(2, 'data');

        // A whole category from the list: also what was on another promotion when asked for, and off again.
        $this->putJson("/api/admin/promotions/{$first->id}/products", ['on' => true, 'replace' => true, 'category_id' => $white->category_id])->assertJsonPath('changed', 2);
        $this->assertSame([$first->id, $first->id, $first->id], $on());
        $this->deleteJson("/api/admin/categories/{$white->category_id}/promotion")->assertOk()->assertJsonPath('changed', 2);
        $this->assertSame([null, null, $first->id], $on());
        $this->putJson("/api/admin/promotions/{$sale}/products", ['on' => true, 'category_id' => $white->category_id])->assertJsonPath('changed', 2);

        $this->deleteJson("/api/admin/promotions/{$sale}")->assertNoContent();
        $this->assertSame([null, null, $first->id], $on());
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['stock']]));
        $this->deleteJson("/api/admin/categories/{$white->category_id}/promotion")->assertForbidden();
        $this->putJson("/api/admin/products/{$white->id}/promotion", ['promotion_id' => $first->id])->assertForbidden();
        $this->postJson('/api/admin/promotions', $form)->assertForbidden();
        $this->getJson("/api/admin/promotions/{$first->id}/categories")->assertForbidden();
    }

    public function test_different_items_of_one_category_count_together_and_the_cheapest_is_free(): void
    {
        $promotion = ['promotion_id' => $this->promotion()->id];
        $ten = $this->product($promotion);
        $six = $this->product(['name' => 'ខ្សែក ខ', 'price' => 9, 'sale_price' => 6] + $promotion);
        $seven = $this->product(['name' => 'ខ្សែក គ', 'price' => 7] + $promotion);
        $ring = $this->product(['name' => 'ចិញ្ចៀន', 'price' => 2, 'category_id' => Category::create(['name' => 'ចិញ្ចៀន', 'icon' => 'ring'])->id] + $promotion);
        $plain = $this->product(['name' => 'ខ្សែក ឃ', 'price' => 1]);
        $send = fn (float $subtotal, array $lines) => $this->postJson('/api/shop/orders', ['subtotal' => $subtotal,
            'items' => collect($lines)->map(fn ($quantity, $id) => ['product_id' => $id, 'quantity' => $quantity])->values()->all()] + $this->orderPayload($ten));

        $send(17, [$ten->id => 1, $six->id => 1, $seven->id => 1])->assertCreated()->assertJsonPath('items.*.free_quantity', [0, 1, 0]);
        $this->travel(2)->minutes();
        // Another category, or an item without the promotion, does not fill up the three.
        $send(19, [$ten->id => 1, $seven->id => 1, $ring->id => 1])->assertCreated()->assertJsonPath('items.*.free_quantity', [0, 0, 0]);
        $this->travel(2)->minutes();
        $send(18, [$ten->id => 1, $seven->id => 1, $plain->id => 1])->assertCreated();
        $this->travel(2)->minutes();
        // Six pieces: the two cheapest.
        $send(37, [$ten->id => 3, $six->id => 1, $seven->id => 2])->assertCreated()->assertJsonPath('items.*.free_quantity', [0, 1, 1]);
    }

    public function test_any_buy_and_free_numbers_count_the_free_pieces(): void
    {
        $free = fn (int $buy, int $get, int ...$pieces) => array_sum(FreePieces::count(array_map(
            fn ($quantity) => ['group' => 'a', 'price' => 5.0, 'quantity' => $quantity, 'buy' => $buy, 'free' => $get], $pieces)));
        $this->assertSame([0, 1, 1, 2], [$free(1, 1, 1), $free(1, 1, 2), $free(1, 1, 3), $free(1, 1, 2, 2)]);
        // Three taken of buy 2, get 2: the third is free already.
        $this->assertSame([0, 1, 2, 2, 2, 3], array_map(fn ($n) => $free(2, 2, $n), [2, 3, 4, 5, 6, 7]));
        $this->assertSame([0, 1, 1], [$free(5, 1, 5), $free(5, 1, 6), $free(5, 1, 11)]);
    }

    public function test_a_product_can_be_made_in_several_colours_at_once(): void
    {
        $this->signIn();
        $category = Category::create(['name' => 'ក្រវិល', 'icon' => 'earrings']);
        $form = ['category_id' => $category->id, 'name' => 'ក្រវិលមូល', 'variant' => 'មាស', 'cost' => 2, 'price' => 6, 'sale_price' => null,
            'low_stock' => 3, 'images' => [], 'is_visible' => true, 'is_featured' => false, 'stock' => 5, 'sku' => 'A1'];
        $colours = [['variant' => 'ស', 'stock' => 4, 'sku' => null, 'images' => ['/uploads/products/white.jpg']], ['variant' => 'ខ្មៅ', 'stock' => 0, 'sku' => 'A3', 'images' => []]];
        $make = fn (array $extra) => $this->postJson('/api/admin/products', $extra + $form);

        $make(['colours' => $colours, 'variant' => null])->assertJsonValidationErrors('variant');
        $make(['colours' => [$colours[0], $colours[0]]])->assertJsonValidationErrors('colours.1.variant');
        $make(['colours' => [['variant' => 'មាស']]])->assertJsonValidationErrors('colours.0.variant');
        $make(['colours' => [['variant' => 'ស', 'sku' => 'A1']]])->assertJsonValidationErrors('colours.0.sku');
        $this->assertSame(0, Product::count());

        $id = $make(['colours' => $colours])->assertCreated()->assertJsonPath('name', 'ក្រវិលមូល – មាស')->json('id');
        // In the order of the form.
        $made = Product::find($id)->colours()->get();
        $this->assertSame(['ក្រវិលមូល – មាស', 'ក្រវិលមូល – ស', 'ក្រវិលមូល – ខ្មៅ'], $made->pluck('name')->all());
        $this->assertSame([5, 4, 0], $made->pluck('stock')->all());
        $this->assertSame([6.0, 6.0, 6.0], $made->pluck('price')->all());
        $this->assertSame(['A1', sprintf('MS%04d', $made[1]->id), 'A3'], $made->pluck('sku')->all());
        $this->assertSame([[], ['/uploads/products/white.jpg'], []], $made->pluck('images')->all());
        $this->getJson('/api/shop/products')->assertJsonCount(1, 'data');

        // A colour may have prices of its own; left empty, they are those of the first colour.
        $make(['colours' => [['variant' => 'ស', 'sale_price' => 6]], 'sku' => null])->assertJsonValidationErrors('colours.0.sale_price');
        $priced = $make(['name' => 'ក្រវិលការ៉េ', 'sku' => null, 'sale_price' => 5, 'colours' => [['variant' => 'ស', 'cost' => 3, 'price' => 9], ['variant' => 'ខ្មៅ', 'price' => null, 'sale_price' => 4], ['variant' => 'ខៀវ']]])->assertCreated()->json('id');
        $this->assertSame([[2.0, 6.0, 5.0], [3.0, 9.0, null], [2.0, 6.0, 4.0], [2.0, 6.0, 5.0]],
            Product::find($priced)->colours()->get()->map(fn ($p) => [$p->cost, $p->price, $p->sale_price])->all());
        Product::find($priced)->colours()->get()->each->delete();

        // Two more, later.
        $make(['colour_of' => $id, 'variant' => 'ខៀវ', 'sku' => null, 'colours' => [['variant' => 'ក្រហម']]])->assertCreated();
        $this->assertCount(5, Product::find($id)->colours()->get());
        $this->getJson('/api/shop/products')->assertJsonCount(1, 'data');
    }

    public function test_photos_can_live_in_the_database(): void
    {
        config(['filesystems.disks.uploads.driver' => 'database']);
        Storage::forgetDisk('uploads');
        $this->signIn();
        $path = $this->postJson('/api/admin/uploads', ['image' => UploadedFile::fake()->image('a.jpg', 900, 600)])->assertCreated()->json('path');
        $thumb = '/uploads/thumbs/'.pathinfo($path, PATHINFO_FILENAME).'.jpg';

        foreach ([$path, $thumb] as $url) {
            $photo = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->assertNotFalse(getimagesizefromstring($photo->content()));
            $this->assertStringContainsString('immutable', $photo->headers->get('Cache-Control'));
            $this->assertEmpty($photo->headers->getCookies());
        }
        $small = str_replace('/thumbs/', '/small/', $thumb);
        $this->assertSame([320, 213], array_slice(getimagesizefromstring($this->get($small)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->content()), 0, 2));
        $this->get('/uploads/products/missing.jpg')->assertNotFound();
        $this->get('/uploads/small/missing.jpg')->assertNotFound();

        $product = $this->product(['images' => [$path]]);
        $this->deleteJson("/api/admin/products/{$product->id}")->assertNoContent();
        $this->get($path)->assertNotFound();
        $this->get($thumb)->assertNotFound();
    }

    public function test_category_shows_a_photo_of_its_products(): void
    {
        $this->signIn();
        $photo = fn () => $this->getJson('/api/admin/categories')->assertOk()->json('0.photo');
        $this->product();
        $this->assertNull($photo());
        $this->product(['images' => ['/uploads/products/b.jpg'], 'is_featured' => true]);
        $this->product(['images' => ['/uploads/products/c.jpg', '/uploads/products/d.jpg']]);
        $this->product(['images' => ['/uploads/products/e.jpg'], 'is_visible' => false, 'is_featured' => true]);
        $this->assertSame('/uploads/products/b.jpg', $photo());
        Product::query()->update(['is_featured' => false]);
        $this->assertSame('/uploads/products/c.jpg', $photo());
    }

    public function test_deleting_a_product_keeps_old_invoices_and_removes_its_photo(): void
    {
        Storage::fake('uploads');
        $this->signIn();
        $path = $this->postJson('/api/admin/uploads', ['image' => UploadedFile::fake()->image('a.jpg')])->assertCreated()->json('path');
        $file = substr($path, strlen('/uploads/'));
        Storage::disk('uploads')->assertExists([$file, Photo::thumb($file)]);

        $product = $this->product(['images' => [$path]]);
        $id = $this->postJson('/api/admin/sales', $this->salePayload($product))->json('id');
        $this->deleteJson("/api/admin/products/{$product->id}")->assertNoContent();

        Storage::disk('uploads')->assertMissing([$file, Photo::thumb($file)]);
        $this->getJson("/api/admin/sales/{$id}")->assertOk()->assertJsonPath('items.0.product_name', 'ខ្សែកប្រាក់');
        $this->postJson("/api/admin/sales/{$id}/cancel")->assertOk();
    }

    public function test_only_images_can_be_uploaded(): void
    {
        $this->signIn();

        $this->postJson('/api/admin/uploads', ['image' => UploadedFile::fake()->create('x.php', 5)])->assertUnprocessable();
    }

    /** A made-up KHQR code with a correct checksum. */
    private const KHQR = '00020101021130490013testkhqr@test01150000000000000010209Test Bank5204581453031165802KH5909TEST SHOP6009Siem Reap63044030';

    /** The same for a person's account, without a merchant number. */
    private const KHQR_ACLEDA = '00020101021129400013testkhqr@aclb01090120000000206ACLEDA390800042CCY5204599953031165802KH5909TEST SHOP6010Phnom Penh63041E7E';

    public function test_an_order_paid_by_the_code_on_the_website_is_accepted_by_itself(): void
    {
        config(['services.telegram.token' => '123:abc']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $last = fn () => Http::recorded()->map(fn ($pair) => $pair[0]->data())->last();
        $trx = 0;
        $money = function (string $amount) use (&$trx) {
            $trx++;
            $this->postJson('/api/telegram', ['message' => ['date' => now()->timestamp, 'chat' => ['id' => -100, 'type' => 'supergroup'], 'from' => ['id' => 500, 'is_bot' => true, 'first_name' => 'PayWay by ABA'],
                'text' => "{$amount} paid by TEST PAYER (*123) on Dec 31, 07:44 PM via ABA PAY at TEST SHOP. Trx. ID: {$trx}, APV: 593266."]], ['X-Telegram-Bot-Api-Secret-Token' => app(TelegramBot::class)->secret()])->assertOk();
        };
        User::factory()->create(['role' => 'owner'])->forceFill(['telegram_chat_id' => '77'])->save();
        $product = $this->product(['price' => 7], 20);
        $order = function (int $qty = 1) use ($product): Order {
            $key = $this->postJson('/api/shop/orders', $this->orderPayload($product, ['subtotal' => 7 * $qty], $qty))->assertCreated()->json('request_key');

            return Order::firstWhere('request_key', $key);
        };
        $show = fn (Order $order, int $currency = 116) => $this->get("/api/shop/orders/{$order->request_key}/khqr?currency={$currency}");

        // Only with a code and with a group that tells what was paid. Until then the shop is paid in Telegram.
        Setting::create(['key' => 'shop_khqr', 'value' => self::KHQR]);
        $this->assertSame('telegram', $order()->payment);
        $this->getJson('/api/shop')->assertJsonPath('settings.pay_online', false);
        $show(Order::first())->assertNotFound();
        Order::query()->delete();
        Setting::create(['key' => 'bank_group', 'value' => '-100']);
        $this->getJson('/api/shop')->assertJsonPath('settings.pay_online', true);

        $first = $order();
        $this->assertSame('khqr', $first->payment);
        $this->getJson("/api/shop/orders/{$first->request_key}")->assertJsonPath('progress', 'new')->assertJsonPath('invoice', null);
        // The code has not been shown yet: this is somebody else's money.
        $money('$7.00');
        $this->assertSame('new', $first->refresh()->status);
        $changed = $first->updated_at;
        $show($first)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertEquals($changed, $first->refresh()->updated_at);
        $this->get('/api/shop/orders/'.Str::uuid().'/khqr')->assertNotFound();
        $money('$7.01');
        $this->assertSame('new', $first->refresh()->status);
        $money('៛28,700');
        $sale = $first->refresh()->sale;
        $this->assertSame(['done', 'paid', 'aba', true, null, 'TEST PAYER (*123)'], [$first->status, $sale->status, $sale->payment_method, $sale->in_riel, $sale->user_id, $sale->bankPayment->payer]);
        $this->assertSame(19, $product->refresh()->stock);
        $this->getJson("/api/shop/orders/{$first->request_key}")->assertJsonPath('progress', 'paid')->assertJsonPath('invoice.invoice_no', $sale->invoice_no)->assertJsonPath('invoice.items.0.line_total', 7)
            ->assertDontSee('TEST PAYER')->assertDontSee('cost')->assertDontSee('khqr_shown_at');
        $this->assertStringContainsString($sale->invoice_no, $last()['text']);
        $this->assertStringContainsString('TEST PAYER', $last()['text']);
        $show($first)->assertNotFound();
        // An hour later nobody has the code open any more, so staff are asked.
        $late = $order(2);
        $show($late, 840)->assertOk();
        $this->travel(1)->hours();
        $money('$14.00');
        $this->assertSame('new', $late->refresh()->status);
        $this->assertSame("aba:{$late->id}", $last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        // Two customers with the same amount: staff decide.
        $two = [$order(3), $order(3)];
        array_map(fn ($o) => $show($o)->assertOk(), $two);
        $money('$21.00');
        $this->assertSame(['new', 'new'], array_map(fn ($o) => $o->refresh()->status, $two));
        $this->assertCount(2, $last()['reply_markup']['inline_keyboard']);

        // A till that waits for the same amount: neither takes it alone, the cashier is asked.
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]));
        $till = fn () => $this->getJson('/api/admin/khqr/payment?amount=28&in_riel=0&waited=5')->assertOk();
        $web = $order(4);
        $show($web)->assertOk();
        $till()->assertJsonPath('payment', null)->assertJsonPath('website', false);
        $money('$28.00');
        $this->assertSame('new', $web->refresh()->status);
        $till()->assertJsonPath('payment', null)->assertJsonPath('website', true)->assertJsonPath('earlier.money', '$28.00');
        // The till has closed its window: the next one is the website's.
        $this->travel(20)->seconds();
        $money('$28.00');
        $this->assertSame('done', $web->refresh()->status);
    }

    private function orderPayload(Product $product, array $extra = [], int $qty = 2): array
    {
        return $extra + [
            'request_key' => (string) Str::uuid(), 'name' => 'សុខា', 'phone' => '012 345 678', 'area' => 'siem_reap',
            'address' => 'ភូមិវត្តបូព៌', 'subtotal' => $qty * $product->sellingPrice(),
            'items' => [['product_id' => $product->id, 'quantity' => $qty]],
        ];
    }

    public function test_grab_delivery_is_priced_by_the_distance_from_the_shop(): void
    {
        $product = $this->product(['sale_price' => 8]);
        $this->withoutMiddleware(ThrottleRequests::class);
        // 0.027 degrees north of the shop: 3 km straight, 3.9 km by road.
        $pin = ['address' => '', 'delivery' => 'grab', 'latitude' => 13.387, 'longitude' => 103.86];
        $send = fn (array $extra) => $this->postJson('/api/shop/orders', $this->orderPayload($product, $extra));

        // Before the shop is on the map, the shop tells the fee.
        $send($pin)->assertCreated()->assertJsonPath('delivery', 'grab')->assertJsonPath('delivery_fee', null)->assertJsonPath('total', 16);

        $form = ['shop_name' => 'Muoy Shop', 'exchange_rate' => 4000];
        $this->signIn();
        $this->putJson('/api/admin/settings', $form + ['shop_lat' => 13.36])->assertJsonValidationErrors('shop_lng');
        $this->putJson('/api/admin/settings', $form + ['shop_lat' => 13.36, 'shop_lng' => 103.86])->assertOk()->assertJsonPath('grab_per_km', '1000');

        // 1,500 + 3.9 x 1,000 = 5,400 riel.
        $order = $send($pin + ['delivery_fee' => 1.35])->assertCreated()->assertJsonPath('distance_km', 3.9)
            ->assertJsonPath('delivery_fee', 1.35)->assertJsonPath('total', 17.35)->assertJsonPath('address', 'ទីតាំងលើផែនទី')->json();
        $this->assertStringContainsString('q=13.387,103.86', Order::firstWhere('order_no', $order['order_no'])->mapUrl());
        // Next door costs the minimum, 2,500 riel.
        $send(['latitude' => 13.3601, 'delivery_fee' => 0.63] + $pin)->assertCreated()->assertJsonPath('delivery_fee', 0.63);
        // Not the price that the customer's browser says, no pin, too far away, outside the country.
        $send($pin + ['delivery_fee' => 0])->assertJsonValidationErrors('delivery_fee');
        $send(['latitude' => null, 'longitude' => null] + $pin)->assertJsonValidationErrors('latitude');
        $send(['latitude' => 11.55, 'longitude' => 104.92] + $pin)->assertJsonValidationErrors('latitude');
        $send(['latitude' => 48.8, 'longitude' => 2.3] + $pin)->assertJsonValidationErrors('latitude');

        // A pin without Grab keeps the shop's own fee. Another province needs an address, and never Grab.
        $send(['delivery' => null] + $pin)->assertCreated()->assertJsonPath('delivery', null)->assertJsonPath('delivery_fee', null)->assertJsonPath('latitude', 13.387);
        $send(['area' => 'province'] + $pin)->assertJsonValidationErrors('address');
        // Without Grab and without an address the customer comes to the shop: nothing to deliver, and no address to remember.
        Setting::updateOrCreate(['key' => 'delivery_siem_reap'], ['value' => '1.5']);
        $this->travel(2)->minutes();
        $send([])->assertCreated()->assertJsonPath('delivery_fee', 1.5);
        $fetched = $send(['address' => ''])->assertCreated()->assertJsonPath('delivery_fee', 0)->assertJsonPath('address', Order::AT_THE_SHOP)->json('order_no');
        $this->signIn();
        $this->postJson("/api/admin/orders/{$fetched}/accept", ['payment_method' => 'cash'])->assertOk();
        $this->assertNull(Customer::firstWhere('phone', '012345678')->address);
        $send(['area' => 'province', 'address' => 'ភ្នំពេញ'] + $pin)->assertCreated()->assertJsonPath('delivery', null)->assertJsonPath('latitude', null);
    }

    public function test_a_customers_discount_comes_off_their_website_order(): void
    {
        $product = $this->product();
        $this->signIn();
        $this->postJson('/api/admin/customers', ['name' => 'X', 'discount' => 101])->assertJsonValidationErrors('discount');
        $id = $this->postJson('/api/admin/customers', ['name' => 'Chan Dara', 'phone' => '+855 98 700 100', 'discount' => 15])->assertCreated()->assertJsonPath('discount', 15)->json('id');
        $ask = fn (string $name, string $phone) => $this->postJson('/api/shop/discount', ['name' => $name, 'phone' => $phone])->assertOk()->json();
        $this->assertSame(['percent' => 15], $ask('chan  dara', '098700100'));
        // Both must be right.
        $this->assertSame(['percent' => 0], $ask('Chan', '098700100'));
        $this->assertSame(['percent' => 0], $ask('Chan Dara', '098700101'));
        $this->assertSame(['percent' => 0], $ask('Chan Dara', '+98 700 100')); // another country
        $match = fn (string $phone) => $this->getJson('/api/admin/customers/match?name=Chan+Dara&phone='.$phone)->assertOk()->json('customer.id');
        $this->assertSame([$id, null], [$match('098700100'), $match('098700101')]);

        // 15% off the goods, not off the delivery.
        $who = ['name' => 'Chan Dara', 'phone' => '098 700 100', 'area' => 'province', 'delivery' => 'jt', 'delivery_fee' => 2];
        $order = $this->postJson('/api/shop/orders', $this->orderPayload($product, $who + ['discount' => 3]))->assertCreated()
            ->assertJsonPath('discount_percent', 15)->assertJsonPath('discount', 3)->assertJsonPath('total', 19)->json('order_no');
        // Never the discount that the browser says.
        $this->postJson('/api/shop/orders', $this->orderPayload($product, ['discount' => 3]))->assertJsonValidationErrors('discount');

        $this->postJson("/api/admin/orders/{$order}/accept", ['payment_method' => 'cash'])->assertOk();
        $sale = Sale::first();
        $this->assertSame([20.0, 3.0, 17.0, $id], [$sale->subtotal, $sale->discount, $sale->total, $sale->customer_id]);
        $this->assertSame(1, Customer::count());
        // A fee told by the shop is added to what is left.
        $order = $this->postJson('/api/shop/orders', $this->orderPayload($product, ['area' => 'siem_reap'] + $who))->assertCreated()->assertJsonPath('total', 17)->json('order_no');
        $this->postJson("/api/admin/orders/{$order}/accept", ['payment_method' => 'cash', 'delivery_fee' => 1])->assertOk()->assertJsonPath('total', 18);

        // Saving without the discount keeps it. Staff who may not edit customers cannot give one.
        $this->putJson("/api/admin/customers/{$id}", ['name' => 'Chan Dara', 'phone' => '098700100'])->assertOk()->assertJsonPath('discount', 15);
        $this->putJson("/api/admin/customers/{$id}", ['name' => 'Chan Dara', 'phone' => '098700100', 'discount' => null])->assertOk()->assertJsonPath('discount', 0);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]));
        $this->postJson('/api/admin/customers', ['name' => 'Y', 'discount' => 50])->assertCreated()->assertJsonPath('discount', 0);
    }

    public function test_buy_two_get_one_free_on_chosen_items_but_not_for_customers_with_a_discount(): void
    {
        $this->signIn();
        // Two colours of one item, at 10 and 8 dollars, and something else at 10.
        $gold = $this->product(['name' => 'ក្រវិល – មាស', 'variant' => 'មាស', 'promotion_id' => $this->promotion()->id]);
        $form = ['category_id' => $gold->category_id, 'name' => 'ក្រវិល', 'variant' => 'ស', 'colour_of' => $gold->id, 'cost' => 4, 'price' => 8, 'stock' => 10,
            'low_stock' => 3, 'images' => [], 'is_visible' => true, 'is_featured' => false];
        $white = Product::find($this->postJson('/api/admin/products', $form + ['promotion_id' => $gold->promotion_id])->assertCreated()->json('id'));
        $other = $this->product(['name' => 'ផ្សេង']);
        $this->getJson('/api/admin/products?promotion='.$gold->promotion_id)->assertJsonCount(2, 'data');
        $this->getJson('/api/shop/products?sale=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.promo', ['name' => 'ទិញ 2 ថែម 1', 'buy' => 2, 'free' => 1, 'percent_off' => null]);
        $customer = Customer::create(['name' => 'សុខា', 'phone' => '012345678']);
        $send = fn (float $subtotal, array $lines) => $this->postJson('/api/shop/orders', ['subtotal' => $subtotal,
            'items' => collect($lines)->map(fn ($quantity, $id) => ['product_id' => $id, 'quantity' => $quantity])->values()->all()] + $this->orderPayload($other));

        // Two are two. A customer without a discount gets what everybody gets.
        $send(30, [$gold->id => 2, $other->id => 1])->assertCreated()->assertJsonPath('items.0.free_quantity', 0)->assertJsonPath('discount', 0)->assertJsonPath('total', 30);
        // Four pieces in two colours: one is free, the cheaper one.
        $send(38, [$gold->id => 2, $white->id => 2])->assertJsonValidationErrors('items');
        $order = $send(28, [$gold->id => 2, $white->id => 2])->assertCreated()->assertJsonPath('items.1.free_quantity', 1)->assertJsonPath('items.1.line_total', 8)
            ->assertJsonPath('discount', 0)->assertJsonPath('total', 28)->json('order_no');
        $this->postJson("/api/admin/orders/{$order}/accept", ['payment_method' => 'cash'])->assertOk();
        $sale = Sale::with('items')->first();
        // The free piece leaves the shelf and costs the shop money.
        $this->assertSame([28.0, 16.0], [$sale->total, $sale->cost_total]);
        $this->assertSame([[2, 0], [2, 1]], $sale->items->map(fn ($i) => [$i->quantity, $i->free_quantity])->all());
        $this->assertSame([8, 8], [$gold->refresh()->stock, $white->refresh()->stock]);
        $this->travel(2)->minutes();
        // Six are two free.
        $send(40, [$gold->id => 6])->assertCreated()->assertJsonPath('items.0.free_quantity', 2);

        // One with a discount pays the usual prices less 10%, and nothing is free.
        $customer->update(['discount' => 10]);
        $send(20, [$gold->id => 3])->assertJsonValidationErrors('items');
        $this->travel(2)->minutes();
        $send(40, [$gold->id => 3, $other->id => 1])->assertCreated()->assertJsonPath('items.0.free_quantity', 0)->assertJsonPath('discount', 4)->assertJsonPath('total', 36);
        // Nor does a promotion in percent count for them. Anybody else pays 5.
        $gold->promotion->update(['buy' => null, 'free' => null, 'percent_off' => 50]);
        $this->getJson("/api/shop/products/{$gold->id}")->assertJsonPath('product.sale_price', 5)->assertJsonPath('product.usual_price', 10);
        $send(20, [$gold->id => 2])->assertCreated()->assertJsonPath('items.0.unit_price', 10)->assertJsonPath('total', 18);
        $customer->update(['discount' => 0]);
        $send(10, [$gold->id => 2])->assertCreated()->assertJsonPath('items.0.unit_price', 5)->assertJsonPath('total', 10);
        $gold->promotion->update(['buy' => 2, 'free' => 1, 'percent_off' => null]);
        $this->travel(2)->minutes();

        // At the till.
        $this->postJson('/api/admin/sales', ['items' => [['product_id' => $gold->id, 'quantity' => 3, 'free_quantity' => 1, 'unit_price' => 10]]] + $this->salePayload($gold))
            ->assertCreated()->assertJsonPath('total', 20)->assertJsonPath('items.0.free_quantity', 1);
        // Switched off for one colour is off for the item.
        $this->putJson("/api/admin/products/{$white->id}", $form + ['promotion_id' => null])->assertOk();
        $this->assertNull($gold->refresh()->promotion_id);
        $send(30, [$gold->id => 3])->assertCreated()->assertJsonPath('discount', 0);
    }

    public function test_orders_to_a_province_go_with_the_chosen_courier(): void
    {
        $product = $this->product();
        $send = fn (array $extra) => $this->postJson('/api/shop/orders', $this->orderPayload($product, $extra + ['area' => 'province']));

        $order = $send(['delivery' => 'jt', 'delivery_fee' => 2])->assertCreated()
            ->assertJsonPath('delivery', 'jt')->assertJsonPath('delivery_fee', 2)->assertJsonPath('total', 22)->json();
        $this->assertSame('តាមខេត្ត · J&T', Order::firstWhere('order_no', $order['order_no'])->deliveryText());
        $send(['delivery' => 'vireak', 'delivery_fee' => 3])->assertCreated()->assertJsonPath('total', 23);
        // Never the price that the browser says.
        $send(['delivery' => 'vireak', 'delivery_fee' => 2])->assertJsonValidationErrors('delivery_fee');
        $send(['delivery' => 'dhl'])->assertJsonValidationErrors('delivery');
        Setting::create(['key' => 'delivery_jt', 'value' => '']);
        $this->travel(2)->minutes();
        $send(['delivery' => 'jt', 'delivery_fee' => null])->assertCreated()->assertJsonPath('delivery', 'jt')->assertJsonPath('delivery_fee', null);
        // In town there is no courier.
        $send(['area' => 'siem_reap', 'delivery' => 'jt'])->assertCreated()->assertJsonPath('delivery', null);
    }

    public function test_an_order_from_the_website_waits_until_staff_accept_it(): void
    {
        Setting::create(['key' => 'delivery_siem_reap', 'value' => '1.5']);
        $product = $this->product(['sale_price' => 8]);
        $payload = $this->orderPayload($product);

        $answer = $this->postJson('/api/shop/orders', $payload)->assertCreated()
            ->assertJsonPath('subtotal', 16)->assertJsonPath('delivery_fee', 1.5)->assertJsonPath('total', 17.5)->json();
        $this->assertStringNotContainsString('cost', json_encode($answer));
        // The same tap sent twice is one order.
        $this->postJson('/api/shop/orders', $payload)->assertOk()->assertJsonPath('order_no', $answer['order_no']);
        $this->assertSame(1, Order::count());
        // The customer's page follows the order with its own key.
        $follow = "/api/shop/orders/{$payload['request_key']}";
        $this->getJson($follow)->assertOk()->assertJsonPath('progress', 'new');
        $this->getJson('/api/shop/orders/'.Str::uuid())->assertNotFound();
        $this->getJson('/api/shop/orders/1')->assertNotFound();
        // Nothing is sold yet.
        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $product->refresh()->stock);

        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]));
        $this->getJson('/api/admin/orders/waiting')->assertJsonPath('count', 1);
        // The list holds invoiced orders. The others are found by asking or searching for them.
        $this->getJson('/api/admin/orders')->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/orders?status=new')->assertJsonCount(1, 'data');
        $this->getJson('/api/admin/orders?search=ORD-')->assertJsonCount(1, 'data');
        $order = Order::first();
        $this->getJson("/api/admin/orders/{$order->id}")->assertOk()->assertJsonPath('items.0.product.stock', 10)->assertJsonMissingPath('request_key');
        $this->postJson("/api/admin/orders/{$order->id}/accept", ['payment_method' => 'aba'])->assertOk()->assertJsonPath('status', 'done');

        $this->getJson($follow)->assertJsonPath('progress', 'paid')->assertJsonMissingPath('sale');
        $sale = Sale::first();
        $this->assertSame(['website', 'aba', 'paid', 16.0], [$sale->channel, $sale->payment_method, $sale->status, $sale->total]);
        $this->assertSame(8, $product->refresh()->stock);
        $this->assertSame('ភូមិវត្តបូព៌', Customer::firstWhere('phone', '012345678')->address);
        // Accepting or cancelling again changes nothing.
        $this->postJson("/api/admin/orders/{$order->id}/accept", ['payment_method' => 'aba'])->assertUnprocessable();
        $this->postJson("/api/admin/orders/{$order->id}/cancel")->assertUnprocessable();
        $this->assertSame(1, Sale::count());
        $this->getJson('/api/admin/orders/waiting')->assertJsonPath('count', 0);
        $this->getJson('/api/admin/orders')->assertJsonCount(1, 'data');
    }

    public function test_a_new_order_rings_until_somebody_has_seen_it(): void
    {
        $make = fn (string $no, array $more = []) => Order::forceCreate(['order_no' => $no, 'request_key' => (string) Str::uuid(), 'name' => 'Dara', 'phone' => '012345678', 'area' => 'siem_reap', 'address' => 'x', 'payment' => 'khqr', 'subtotal' => 5, 'total' => 5, 'status' => 'new', ...$more]);
        $stopped = $make('ORD-1');
        $opened = $make('ORD-2');
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);
        $make('ORD-3', ['status' => 'done', 'user_id' => $staff->id]);
        $make('ORD-4', ['status' => 'done']); // paid by KHQR before any phone asked
        $make('ORD-5', ['status' => 'cancelled']);
        $this->actingAs($staff);
        $ringing = fn () => collect($this->getJson('/api/admin/orders/pulse')->assertOk()->json('recent'))->where('rings', true)->pluck('order_no')->sort()->values()->all();

        $this->assertSame(['ORD-1', 'ORD-2', 'ORD-4'], $ringing());
        $stamp = $this->getJson('/api/admin/orders/waiting')->assertJsonCount(5, 'recent')->json('stamp');
        $this->postJson('/api/admin/orders/seen', ['ids' => [$stopped->id]])->assertNoContent();
        $this->getJson('/api/admin/orders/ORD-2')->assertOk()->assertJsonMissingPath('seen_at');
        $this->assertSame(['ORD-4'], $ringing());
        $this->assertNotNull($opened->refresh()->seen_at);
        $this->assertSame($stamp, $this->getJson('/api/admin/orders/waiting')->json('stamp')); // lists need not load again
        $this->travel(25)->hours();
        $this->assertSame([], $ringing());
    }

    public function test_cash_on_delivery_order_is_an_unpaid_sale_and_a_cancelled_order_is_none(): void
    {
        $product = $this->product();
        $this->postJson('/api/shop/orders', $this->orderPayload($product, ['area' => 'province']))
            ->assertCreated()->assertJsonPath('delivery_fee', null)->assertJsonPath('total', 20);
        $this->postJson('/api/shop/orders', $this->orderPayload($product))->assertCreated();
        [$first, $second] = Order::orderBy('id')->get()->all();

        $this->signIn();
        $this->postJson("/api/admin/orders/{$first->id}/accept", ['payment_method' => 'cod', 'delivery_fee' => 2.5])->assertOk()->assertJsonPath('sale.status', 'unpaid')->assertJsonPath('total', 22.5);
        $this->assertSame(['confirmed', 20.0], [$first->fresh()->progress(), Sale::first()->total]);
        $this->postJson("/api/admin/orders/{$second->id}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->assertSame(1, Sale::count());
        $this->assertSame(8, $product->refresh()->stock);
        $this->getJson('/api/admin/orders?status=cancelled&search=012345')->assertJsonCount(1, 'data')->assertJsonPath('data.0.items_count', 2);
    }

    public function test_the_shop_decides_prices_and_what_can_be_ordered(): void
    {
        $product = $this->product();
        $hidden = $this->product(['name' => 'លាក់', 'is_visible' => false]);
        $gone = $this->product(['name' => 'អស់'], 0);

        $this->postJson('/api/shop/orders', $this->orderPayload($product, ['subtotal' => 1]))->assertJsonValidationErrors('items');
        $this->postJson('/api/shop/orders', $this->orderPayload($hidden))->assertJsonValidationErrors('items');
        $this->postJson('/api/shop/orders', $this->orderPayload($gone))->assertJsonValidationErrors('items');
        $this->postJson('/api/shop/orders', $this->orderPayload($product, ['phone' => 'abc', 'name' => '']))->assertJsonValidationErrors(['phone', 'name']);
        $tooMany = $this->postJson('/api/shop/orders', $this->orderPayload($product, [], 11))->assertJsonValidationErrors('items');
        $this->assertStringNotContainsString('10', $tooMany->json('message'));
        $this->assertSame(0, Order::count());
        // One visitor cannot flood the shop with orders.
        $this->postJson('/api/shop/orders', $this->orderPayload($product))->assertTooManyRequests();

        $this->getJson("/api/shop/cart?ids={$product->id},{$hidden->id},{$gone->id}")->assertOk()->assertJsonCount(2)->assertDontSee('"stock"', false)->assertDontSee('"cost"', false);
        $this->getJson('/api/shop/cart?ids=1;2')->assertUnprocessable();
    }

    public function test_customers_pay_the_shop_in_telegram_only(): void
    {
        // A page left open since before the choice was taken away still sends one.
        $this->postJson('/api/shop/orders', $this->orderPayload($this->product(), ['payment' => 'cards']))->assertCreated()->assertJsonPath('payment', 'telegram');
        Setting::create(['key' => 'payway_link', 'value' => 'https://example.com/pay']);
        $this->getJson('/api/shop')->assertOk()->assertDontSee('payway')->assertDontSee('pay_on_website');
    }

    public function test_orders_can_be_accepted_from_telegram_by_linked_accounts_only(): void
    {
        config(['services.telegram.token' => '123:abc']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'muoy_test_bot']])]);
        $sent = fn (string $method) => Http::recorded(fn ($r) => str_ends_with($r->url(), "/{$method}"))->map(fn ($pair) => $pair[0]->data())->values();
        $secret = ['X-Telegram-Bot-Api-Secret-Token' => app(TelegramBot::class)->secret()];
        $write = fn (string $chat, string $text) => $this->postJson('/api/telegram', ['message' => ['chat' => ['id' => $chat, 'type' => 'private'], 'text' => $text]], $secret)->assertOk();
        $tap = fn (string $from, string $data) => $this->postJson('/api/telegram', ['callback_query' => ['id' => '9', 'from' => ['id' => $from], 'data' => $data, 'message' => ['message_id' => 5, 'chat' => ['id' => $from]]]], $secret)->assertOk();
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);

        // Linking: the code works once, and only over https.
        $this->actingAs($staff)->postJson('/api/account/telegram')->assertUnprocessable();
        $url = $this->postJson('https://localhost/api/account/telegram')->assertOk()->json('url');
        $this->assertStringStartsWith('https://t.me/muoy_test_bot?start=', $url);
        $this->assertSame('https://localhost/api/telegram', $sent('setWebhook')[0]['url']);
        $code = Str::after($url, 'start=');
        $write('77', "/start {$code}");
        $write('88', "/start {$code}");
        $this->assertSame('77', $staff->refresh()->telegram_chat_id);
        $this->assertSame(1, User::whereNotNull('telegram_chat_id')->count());
        $this->getJson('/api/me')->assertJsonPath('user.telegram', true)->assertJsonMissingPath('user.telegram_chat_id');

        // A new order goes to the linked account, and nothing is sold yet.
        $product = $this->product();
        $this->postJson('/api/shop/orders', $this->orderPayload($product))->assertCreated();
        $order = Order::first();
        $message = $sent('sendMessage')->last();
        $this->assertSame('77', $message['chat_id']);
        $this->assertStringContainsString($order->order_no, $message['text']);
        $this->assertSame(0, Sale::count());

        // Without the secret, or from an account that is not linked, nothing happens.
        $this->postJson('/api/telegram', ['callback_query' => ['id' => '9', 'from' => ['id' => '77'], 'data' => "do-aba:{$order->id}"]])->assertNotFound();
        $tap('88', "do-aba:{$order->id}");
        // The first tap only asks.
        $tap('77', "aba:{$order->id}");
        $this->assertSame(0, Sale::count());
        $this->assertStringContainsString("do-aba:{$order->id}", json_encode($sent('editMessageText')->last()));

        $tap('77', "do-aba:{$order->id}");
        $tap('77', "do-aba:{$order->id}");
        $sale = Sale::sole();
        $this->assertSame(['aba', 'paid', $staff->id], [$sale->payment_method, $sale->status, $sale->user_id]);
        $this->assertStringContainsString($sale->invoice_no, $sent('editMessageText')->last()['text']);
        $this->assertSame(8, $product->refresh()->stock);

        // Cancelling sells nothing. A switched-off account can no longer do it.
        $this->postJson('/api/shop/orders', $this->orderPayload($product))->assertCreated();
        $second = Order::latest('id')->first();
        $staff->update(['is_active' => false]);
        $tap('77', "do-cancel:{$second->id}");
        $this->assertSame('new', $second->refresh()->status);
        $staff->update(['is_active' => true]);
        $tap('77', "do-cancel:{$second->id}");
        $this->assertSame('cancelled', $second->refresh()->status);
        $this->assertSame(1, Sale::count());
    }

    public function test_accepting_confirms_the_order_to_the_customer_as_the_shop(): void
    {
        config(['services.telegram.token' => '123:abc']);
        Http::preventStrayRequests();
        $owner = '77';
        $mayDelete = true;
        Http::fake([
            '*/getBusinessConnection' => function () use (&$owner) {
                return Http::response(['ok' => true, 'result' => ['id' => 'conn-1', 'is_enabled' => true, 'user' => ['id' => (int) $owner]]]);
            },
            '*/sendPhoto' => Http::response(['ok' => true, 'result' => ['message_id' => 901]]),
            '*/deleteBusinessMessages' => function () use (&$mayDelete) {
                return Http::response(['ok' => $mayDelete], $mayDelete ? 200 : 400);
            },
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true]),
        ]);
        $calls = fn (string $method) => Http::recorded(fn ($r) => str_ends_with($r->url(), "/{$method}"))->map(fn ($pair) => $pair[0])->values();
        $confirmed = fn () => Http::recorded(fn ($r) => isset($r['business_connection_id'], $r['text']))->map(fn ($pair) => $pair[0]->data())->values();
        $secret = ['X-Telegram-Bot-Api-Secret-Token' => app(TelegramBot::class)->secret()];
        $hear = fn (string $from, string $text) => $this->postJson('/api/telegram', ['business_message' => ['business_connection_id' => 'conn-1', 'from' => ['id' => (int) $from], 'chat' => ['id' => 555, 'type' => 'private'], 'text' => $text]], $secret)->assertOk();
        User::factory()->create()->forceFill(['telegram_chat_id' => '77'])->save();
        Setting::create(['key' => 'shop_khqr', 'value' => self::KHQR]);
        $asked = fn () => Http::recorded(fn ($r) => str_ends_with($r->url(), '/sendPhoto'))->map(fn ($pair) => $pair[0])->values();
        $this->signIn();
        $this->postJson('/api/shop/orders', $this->orderPayload($this->product()))->assertCreated();
        $order = Order::first();

        // Not the order's phone number, not the customer, or not the shop's account: the chat is not remembered.
        $hear('555', "{$order->order_no} 099 999 999");
        $hear('77', "{$order->order_no} {$order->phone}");
        $owner = '88';
        $hear('555', "{$order->order_no} {$order->phone}");
        $this->assertNull($order->refresh()->telegram_chat_id);
        $this->assertCount(0, $asked());
        $owner = '77';
        $hear('555', "{$order->order_no} {$order->phone}");
        $this->assertSame('555', $order->refresh()->telegram_chat_id);
        // The answer is one KHQR picture, however often the customer sends the order.
        $hear('555', "{$order->order_no} {$order->phone}");
        $this->assertCount(1, $asked());
        $this->assertTrue($asked()[0]->hasFile('photo'));
        $this->assertStringContainsString('conn-1', $asked()[0]->body());
        $this->assertStringContainsString('82,000 ៛ ($20.00)', $asked()[0]->body());
        $this->assertCount(0, $confirmed());
        $this->assertCount(0, $calls('deleteBusinessMessages'));
        // The bot told the shop about it, so the menu does not.
        $this->getJson('/api/admin/orders/waiting')->assertJsonPath('count', 0);
        // Opened by its own number, or by the database's number as in older links.
        $this->getJson("/api/admin/orders/{$order->order_no}")->assertOk()->assertJsonPath('id', $order->id);
        $this->getJson('/api/admin/orders/ORD-99999')->assertNotFound();
        $this->getJson("/api/admin/orders/{$order->id}")->assertJsonPath('customer_message', null)->assertJsonMissingPath('telegram_chat_id');

        $answer = $this->postJson("/api/admin/orders/{$order->id}/accept", ['payment_method' => 'aba'])->assertOk()->json();
        $this->assertNotNull($answer['customer_told_at']);
        $this->assertCount(1, $confirmed());
        $this->assertSame(['conn-1', '555', $answer['customer_message']], [$confirmed()[0]['business_connection_id'], $confirmed()[0]['chat_id'], $confirmed()[0]['text']]);
        $this->assertStringContainsString(Sale::sole()->invoice_no, $answer['customer_message']);
        // The code goes away, so that nobody pays twice.
        $this->assertSame(['business_connection_id' => 'conn-1', 'message_ids' => [901]], $calls('deleteBusinessMessages')->sole()->data());
        $this->assertNull($order->refresh()->khqr_message_id);
        $this->assertCount(0, $calls('editMessageMedia'));

        // An order that was not sent in Telegram is accepted all the same, and staff can send the text by hand.
        $this->postJson('/api/shop/orders', $this->orderPayload($this->product()))->assertCreated();
        $second = Order::latest('id')->first();
        $this->postJson("/api/admin/orders/{$second->id}/accept", ['payment_method' => 'cod'])->assertOk()->assertJsonPath('customer_told_at', null);
        $this->assertCount(1, $confirmed());
        $this->assertCount(1, $calls('deleteBusinessMessages'));

        // Without the right to delete, the picture is replaced by one without a code. Cancelling does the same.
        $mayDelete = false;
        $this->postJson('/api/shop/orders', $this->orderPayload($this->product()))->assertCreated();
        $third = Order::latest('id')->first();
        $hear('555', "{$third->order_no} {$third->phone}");
        $this->assertSame(901, $third->refresh()->khqr_message_id);
        $this->postJson("/api/admin/orders/{$third->id}/cancel")->assertOk()->assertJsonMissingPath('khqr_message_id');
        $this->assertTrue($calls('editMessageMedia')->sole()->hasFile('card'));
        $this->assertNull($third->refresh()->khqr_message_id);
    }

    public function test_the_shops_khqr_code_carries_the_amount_of_an_order(): void
    {
        $this->postJson('/api/shop/orders', $this->orderPayload($this->product(['price' => 6.5]), ['subtotal' => 6.5], 1))->assertCreated();
        $order = Order::first();
        $form = ['shop_name' => 'Muoy Shop', 'exchange_rate' => 4100];
        // Only an owner may say where the money goes, and only with a real code.
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['settings']]));
        $this->putJson('/api/admin/settings', $form + ['shop_khqr' => self::KHQR, 'shop_khqr_acleda' => self::KHQR_ACLEDA])->assertOk()
            ->assertJsonPath('shop_khqr', '')->assertJsonPath('shop_khqr_acleda', '');
        $this->get("/api/admin/orders/{$order->id}/khqr")->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->putJson('/api/admin/settings', $form + ['shop_khqr' => substr(self::KHQR, 0, -1).'1'])->assertJsonValidationErrors('shop_khqr');
        $this->putJson('/api/admin/settings', $form + ['shop_khqr' => self::KHQR])->assertOk()->assertJsonPath('shop_khqr', '1')->assertJsonPath('shop_khqr_acleda', '');
        // The account numbers stay on the server.
        $this->assertStringNotContainsString('testkhqr', $this->getJson('/api/shop')->assertOk()->content());

        $khqr = Khqr::forOrder($order, 'aba', Khqr::DOLLAR);
        $before = Khqr::read(self::KHQR);
        $fields = Khqr::read($khqr['code']);
        $this->assertSame(['12', '840', '6.50'], [$fields['01'], $fields['53'], $fields['54']]);
        // In riel unless somebody asks for dollars.
        $riel = Khqr::read(Khqr::forOrder($order)['code']);
        $this->assertSame(['116', '26700'], [$riel['53'], $riel['54']]);
        $this->assertSame([$before['30'], $before['59'], $before['60']], [$fields['30'], $fields['59'], $fields['60']]);
        $this->assertSame(['TEST SHOP', 'Merchant ID 000000000000001'], [$khqr['name'], $khqr['note']]);

        // The till shows the same card for any amount, to every account that sells.
        $this->get('/api/admin/khqr?amount=3.25')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame('13300', Khqr::read(Khqr::forAmount(3.25)['code'])['54']);
        $this->getJson('/api/admin/khqr?amount=0')->assertJsonValidationErrors('amount');

        // The second bank, and the currency chosen there and then.
        $this->get('/api/admin/khqr?amount=3.25&bank=acleda')->assertNotFound();
        $this->putJson('/api/admin/settings', $form + ['shop_khqr_acleda' => self::KHQR_ACLEDA])->assertOk()->assertJsonPath('shop_khqr_acleda', '1');
        foreach (['aba', 'acleda'] as $bank) {
            foreach (['840' => '3.25', '116' => '13300'] as $currency => $amount) {
                $this->get("/api/admin/khqr?amount=3.25&bank={$bank}&currency={$currency}")->assertOk()->assertHeader('Content-Type', 'image/png');
                $this->get("/api/admin/orders/{$order->id}/khqr?bank={$bank}&currency={$currency}")->assertOk();
                $fields = Khqr::read(Khqr::forAmount(3.25, $bank, (string) $currency)['code']);
                $this->assertSame([(string) $currency, $amount, $bank === 'aba'], [$fields['53'], $fields['54'], isset($fields['30'])]);
            }
        }
        // Each bank has its own card.
        foreach (['aba' => [907, 1280], 'acleda' => [918, 1242]] as $bank => $size) {
            $this->assertSame($size, array_slice(getimagesizefromstring($this->get("/api/admin/khqr?amount=3.25&bank={$bank}")->getContent()), 0, 2));
        }
        $this->getJson('/api/admin/khqr?amount=1&bank=cash&currency=1')->assertJsonValidationErrors(['bank', 'currency']);

        $picture = $this->get("/api/admin/orders/{$order->id}/khqr")->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertSame([907, 1280], array_slice(getimagesizefromstring($picture), 0, 2));
        $this->postJson("/api/admin/orders/{$order->id}/cancel")->assertOk();
        $this->get("/api/admin/orders/{$order->id}/khqr")->assertNotFound();

        // An accepted order was paid in what the code asked for, unless staff say otherwise.
        foreach ([[['payment_method' => 'aba'], true], [['payment_method' => 'cash'], false], [['payment_method' => 'aba', 'in_riel' => false], false], [['payment_method' => 'cod'], false]] as $i => [$how, $inRiel]) {
            $this->postJson('/api/shop/orders', $this->orderPayload($this->product(['price' => 6.5]), ['subtotal' => 6.5], 1))->assertCreated();
            $this->postJson('/api/admin/orders/'.Order::max('id').'/accept', $how)->assertOk();
            $this->assertSame($inRiel, Sale::latest('id')->first()->in_riel, "case {$i}");
        }
    }

    public function test_inventory_goes_out_to_excel_and_comes_in_again_without_doubles(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner);
        $gold = $this->product(['name' => 'ខ្សែក 9768 – មាស', 'variant' => 'មាស', 'sku' => '9768', 'cost' => 0], 5);
        $this->product(['name' => '=1+1', 'sku' => '000504', 'price' => 3, 'sale_price' => 2.5, 'is_visible' => false], 0);
        $own = $this->product(['name' => 'ទឹកអប់', 'sku' => 'MS0003', 'cost' => 1], 1);
        $file = function (array $rows, string $name = 'inventory.csv') {
            $text = implode("\n", array_map(fn ($row) => implode(',', array_map(fn ($cell) => '"'.str_replace('"', '""', (string) $cell).'"', $row)), $rows));

            return UploadedFile::fake()->createWithContent($name, $text);
        };
        $send = fn (string $url, UploadedFile $file, array $more = []) => $this->post("/api/admin/inventory/{$url}", ['file' => $file] + $more, ['Accept' => 'application/json']);

        // Our own file says the same as the shop, down to the zeros in front of a code.
        $path = $this->get('/api/admin/inventory/export')->assertOk()->getFile()->getPathname();
        $excel = UploadedFile::fake()->createWithContent('a.xlsx', file_get_contents($path));
        $send('preview', $excel)->assertOk()->assertJson(['rows' => 3, 'new' => 0, 'known' => 3, 'update' => ['products' => 0], 'fill' => ['products' => 0], 'problems_count' => 0]);

        // The way Zobaze writes it: colours share a barcode, names have invisible spaces.
        $zobaze = [
            ['CATEGORY', 'ITEM_TYPE', 'ITEM_NAME', 'VARIANT_NAME', 'PRICE', 'COST_PRICE', 'STOCK', 'BARCODE', 'SKU'],
            ['ខ្សែក', 'Unit', "ខ្សែក\u{200B} 9768 ", ' មាស', 12, 1.5, 7, '9768', ''],
            ['ខ្សែក', 'Unit', 'ខ្សែក 9768', 'ប្រាក់', 12, 1.5, 2, '9768', ''],
            ['ខ្សែក', 'Unit', 'ខ្សែក 9768', 'ប្រាក់ ', 12, 1.5, 2, '9768', ''],
            ['', '', '', '', '', '', '', '', ''],
            ['ថ្មី', 'Unit', 'ទឹកអប់', '', 9, 4, 3, '8718657761213', ''],
            ['ថ្មី', 'Unit', 'មួក 1', 'ខ្មៅ', 5, 2, -1, '', ''],
            ['ថ្មី', 'Unit', 'មួក 1', 'ស', '$1,005.50', '', 4, '', ''],
            ['ថ្មី', 'Unit', '', 'ស', 5, 2, 4, '', ''],
            ['ថ្មី', 'Unit', 'មួក 2', '', 'free', 2, 4, '', ''],
            ['ថ្មី', 'Unit', 'មួក 3', '', 5, 2, 1.5, '', ''],
        ];
        $send('preview', $file($zobaze))->assertOk()->assertJson([
            'rows' => 9, 'new' => 3, 'known' => 3, 'categories' => ['ថ្មី'], 'problems_count' => 3,
            'fill' => ['products' => 2, 'cost' => 1, 'sku' => 1], 'update' => ['products' => 2, 'price' => 2, 'cost' => 2, 'stock' => 2],
        ])->assertJsonPath('problems.*.row', [9, 10, 11]);
        $this->assertSame(3, Product::count());

        $send('import', $file($zobaze), ['mode' => 'new', 'visible' => 0])->assertOk()->assertExactJson(['added' => 3, 'changed' => 0]);
        $silver = Product::firstWhere('name', 'ខ្សែក 9768 – ប្រាក់');
        $this->assertSame(['9768-2', 12.0, 1.5, 2, false, $gold->id], [$silver->sku, $silver->price, $silver->cost, $silver->stock, $silver->is_visible, $silver->group_id]);
        $this->assertSame([$gold->id, 5, 0.0, 10.0], [$gold->refresh()->group_id, $gold->stock, $gold->cost, $gold->price]);
        $this->assertSame(2, $silver->stockMovements()->sole()->stock_after);
        [$white, $black] = Product::where('name', 'like', 'មួក 1%')->orderBy('id')->get();
        $this->assertSame([0, 4, 1005.5, 'ថ្មី'], [$black->stock, $white->stock, $white->price, $white->category->name]);
        $this->assertNotNull($white->group_id);
        $this->assertSame($white->group_id, $black->group_id);
        $send('import', $file($zobaze), ['mode' => 'new', 'visible' => 1])->assertOk()->assertExactJson(['added' => 0, 'changed' => 0]);

        // A code that one row has: another colour when the shop's own is in the file as well, else the same product under a new name.
        $head = ['Name', 'Colour', 'Price', 'Barcode'];
        $send('preview', $file([$head, ['ខ្សែក 9768', 'មាស', 10, ''], ['ខ្សែក 9768', 'ខៀវ', 10, '9768']]))->assertJson(['new' => 1, 'known' => 1]);
        $send('preview', $file([$head, ['ខ្សែក 9768', 'ខៀវ', 10, '9768']]))->assertJson(['new' => 0, 'known' => 1]);

        // The till lists what is in stock first, and the newest first within that.
        $listed = collect($this->getJson('/api/admin/products?first=stocked')->assertOk()->json('data'))->map(fn ($p) => $p['stock'] > 0);
        $this->assertSame($listed->sortDesc()->values()->all(), $listed->all());
        $this->assertContains(false, $listed->all());

        // What is missing, then everything the file says.
        $send('import', $file($zobaze), ['mode' => 'fill', 'visible' => 0])->assertOk()->assertExactJson(['added' => 0, 'changed' => 2]);
        $this->assertSame([1.5, 5, '9768'], [$gold->refresh()->cost, $gold->stock, $gold->sku]);
        $this->assertSame([1.0, '8718657761213'], [$own->refresh()->cost, $own->sku]);
        $send('import', $file($zobaze), ['mode' => 'update', 'visible' => 0])->assertOk();
        $this->assertSame([12.0, 7], [$gold->refresh()->price, $gold->stock]);
        $this->assertSame(['type' => 'adjust', 'quantity' => 2], $gold->stockMovements()->latest('id')->first()->only(['type', 'quantity']));

        // Not a list of products, or not a file we read.
        $send('preview', $file([['a', 'b'], [1, 2]]))->assertJsonValidationErrors('file');
        $send('preview', $file($zobaze, 'inventory.pdf'))->assertJsonValidationErrors('file');
        $send('preview', UploadedFile::fake()->createWithContent('a.xlsx', 'not excel'))->assertJsonValidationErrors('file');

        // Staff bring in what they may set, and see no cost.
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['products']]);
        $this->actingAs($staff);
        $send('import', $file([['Name', 'Price', 'Cost', 'Stock'], ['កន្សែង', 2, 1, 6]]), ['mode' => 'update', 'visible' => 1])->assertOk();
        $towel = Product::firstWhere('name', 'កន្សែង');
        $this->assertSame([0.0, 0, true, 'ផ្សេងៗ'], [$towel->cost, $towel->stock, $towel->is_visible, $towel->category->name]);
        $sheet = IOFactory::load($this->get('/api/admin/inventory/export')->assertOk()->getFile()->getPathname())->getActiveSheet();
        $this->assertNotContains('ថ្លៃដើម ($)', $sheet->toArray()[0]);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['stock']]));
        $this->getJson('/api/admin/inventory/export')->assertForbidden();
        $send('preview', $file($zobaze))->assertForbidden();
    }

    public function test_messages_of_the_bank_are_read_exactly(): void
    {
        $end = ' paid by TEST PAYER (*123) on Dec 31, 07:44 PM via ABA KHQR (ACLBKHPPXXX) at TEST SHOP. Trx. ID: 100000000000001, APV: 593266.';
        foreach (['$2.75' => ['USD', 275], '$1,250.00' => ['USD', 125000], '$3' => ['USD', 300], '៛24,600' => ['KHR', 24600], 'KHR 24,600' => ['KHR', 24600], '24,600 ៛' => ['KHR', 24600]] as $money => [$currency, $amount]) {
            $this->assertSame(['currency' => $currency, 'amount' => $amount, 'payer' => 'TEST PAYER (*123)', 'trx_id' => '100000000000001', 'apv' => '593266'], BankGroup::read($money.$end), $money);
        }
        // No currency, something in front, or no transaction: better not read than read wrong.
        foreach (['24,600'.$end, 'Refund $5.00'.$end, '$5.00 paid by TEST', '$1.234'.$end, 'hello'] as $text) {
            $this->assertNull(BankGroup::read($text), $text);
        }
    }

    public function test_money_that_arrives_at_the_bank_finishes_the_sale_at_the_till(): void
    {
        config(['services.telegram.token' => '123:abc']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $said = fn () => Http::recorded()->map(fn ($pair) => $pair[0]->data())->values();
        $secret = ['X-Telegram-Bot-Api-Secret-Token' => app(TelegramBot::class)->secret()];
        $bank = ['id' => 500, 'is_bot' => true, 'first_name' => 'PayWay by ABA', 'username' => 'test_bank_bot'];
        $write = fn (string $text, array $from, int $chat = -100, array $more = []) => $this->postJson('/api/telegram', ['message' => $more + ['date' => time(), 'chat' => ['id' => $chat, 'type' => 'supergroup'], 'from' => $from, 'text' => $text]], $secret)->assertOk();
        $trx = 0;
        $money = function (string $amount, ?array $from = null, int $chat = -100, array $more = []) use ($write, $bank, &$trx) {
            $trx++;
            $write("{$amount} paid by TEST PAYER (*123) on Dec 31, 07:44 PM via ABA PAY at TEST SHOP. Trx. ID: {$trx}, APV: 593266.", $from ?? $bank, $chat, $more);
        };
        $owner = User::factory()->create(['role' => 'owner'])->forceFill(['telegram_chat_id' => '77']);
        $owner->save();
        User::factory()->create(['role' => 'staff', 'permissions' => []])->forceFill(['telegram_chat_id' => '88'])->save();
        $this->actingAs($owner);
        $ask = fn (float $usd, bool $riel = false, int $waited = 5) => $this->getJson('/api/admin/khqr/payment?'.http_build_query(['amount' => $usd, 'in_riel' => (int) $riel, 'waited' => $waited]))->assertOk();

        // Nothing counts until an owner chooses the group.
        $money('$20.00');
        $ask(20)->assertExactJson(['watching' => false]);
        $write('/aba', ['id' => 88]);
        $write('/aba', ['id' => 99]);
        $money('$20.00');
        $this->assertCount(0, $said());
        $this->assertSame(0, BankPayment::count());
        $write('/aba@muoyshop_bot', ['id' => 77]);
        // Only the bank's own bot, in that group.
        $money('$20.00', ['id' => 99, 'is_bot' => false, 'first_name' => 'PayWay by ABA']);
        $money('$20.00', ['id' => 600, 'is_bot' => true, 'first_name' => 'Other bot']);
        $money('$20.00', null, -200);
        $money('$20.00', null, -100, ['sender_chat' => ['id' => -100]]);
        $this->assertSame(0, BankPayment::count());
        $ask(20)->assertJsonPath('watching', true)->assertJsonPath('payment', null);
        $money('$20.00');
        $this->assertSame(1, BankPayment::count());
        // Asking again tells how it stands and forgets nothing. What is kept of the message does not say who paid.
        $write('/aba', ['id' => 77]);
        $this->assertStringContainsString('អានសារ ABA បាន', $said()->last()['text']);
        $this->assertStringNotContainsString('TEST PAYER', Setting::find('bank_heard')->value);
        $money('$20.00', ['id' => 601, 'is_bot' => true, 'first_name' => 'PayWay copy']);
        $this->assertSame(1, BankPayment::count());

        // Exactly this amount in this currency, and one payment for one sale.
        $ask(20.01)->assertJsonPath('payment', null);
        $ask(20, true)->assertJsonPath('payment', null);
        $id = $ask(20)->assertJsonPath('payment.money', '$20.00')->json('payment.id');
        $product = $this->product([], 100);
        $sale = fn (array $extra) => $this->postJson('/api/admin/sales', $this->salePayload($product, $extra + ['payment_method' => 'aba']));
        $sale(['bank_payment_id' => $id, 'in_riel' => true])->assertJsonValidationErrors('bank_payment_id');
        $this->assertSame(0, Sale::count());
        $sale(['bank_payment_id' => $id])->assertCreated()->assertJsonPath('bank_payment.payer', 'TEST PAYER (*123)');
        $sale(['bank_payment_id' => $id])->assertJsonValidationErrors('bank_payment_id');
        $ask(20)->assertJsonPath('payment', null)->assertJsonPath('earlier', null);

        // In riel. Money from before the code was shown is only mentioned.
        $money('៛82,000', null, -100, ['date' => time() - 60]);
        $id = $ask(20, true)->assertJsonPath('payment', null)->assertJsonPath('earlier.money', '82,000 ៛')->json('earlier.id');
        $this->assertSame($id, $ask(20, true, 90)->json('payment.id'));
        // Finished by hand: the money is used up, whether it came before the sale or just after it.
        $sale(['in_riel' => true])->assertCreated()->assertJsonPath('bank_payment.id', $id);
        $sale([])->assertCreated()->assertJsonPath('bank_payment', null);
        $money('$20.00');
        $ask(20)->assertJsonPath('payment', null)->assertJsonPath('earlier', null);
        $this->assertSame(0, BankPayment::whereNull('sale_id')->count());

        // The same message twice is one payment. One that cannot be read is said aloud.
        $trx--;
        $money('$20.00');
        $this->assertSame(3, BankPayment::count());
        $money('20.00');
        $this->assertStringContainsString('មិនបាន', $said()->last()['text']);

        // A website order of this amount is suggested to staff, and accepting it uses the money.
        $this->postJson('/api/shop/orders', $this->orderPayload($this->product(['price' => 7]), ['subtotal' => 7], 1))->assertCreated();
        $order = Order::sole();
        $this->travel(5)->minutes();
        $money(sprintf('$%.2f', $order->total), null, -100, ['date' => now()->timestamp]);
        $this->assertSame("aba:{$order->id}", $said()->last()['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        $this->assertSame('new', $order->refresh()->status);
        $this->postJson("/api/admin/orders/{$order->id}/accept", ['payment_method' => 'aba', 'in_riel' => false])->assertOk();
        $this->assertSame($order->refresh()->sale_id, BankPayment::latest('id')->first()->sale_id);

        // The bot only reads the group: nothing was ever written there.
        $this->assertEmpty($said()->filter(fn ($sent) => isset($sent['text']) && ! in_array((string) $sent['chat_id'], ['77', '88'], true)));
        $this->assertSame(['77'], $said()->filter(fn ($sent) => str_contains($sent['text'] ?? '', 'មិនបាន'))->pluck('chat_id')->map(strval(...))->unique()->values()->all());
    }

    public function test_an_order_is_saved_when_telegram_is_down(): void
    {
        config(['services.telegram.token' => '123:abc']);
        Http::fake(['api.telegram.org/*' => Http::response('', 502)]);
        User::factory()->create()->forceFill(['telegram_chat_id' => '77'])->save();

        $this->postJson('/api/shop/orders', $this->orderPayload($this->product()))->assertCreated();
        $this->assertSame(1, Order::count());
    }

    public function test_settings_reject_unsafe_links(): void
    {
        $this->signIn();
        $form = ['shop_name' => 'Muoy', 'exchange_rate' => 4050];

        $this->putJson('/api/admin/settings', $form + ['facebook' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->putJson('/api/admin/settings', $form)->assertOk();
        $this->getJson('/api/shop')->assertJsonPath('settings.exchange_rate', '4050');
    }

    public function test_demo_data_loads(): void
    {
        $this->seed();
        $this->seed(DemoSeeder::class);

        $this->assertGreaterThan(10, Sale::count());
        $this->assertSame(0, Product::where('stock', '<', 0)->count());
    }

    public function test_zobaze_import_copies_everything_once_and_updates_on_request(): void
    {
        Storage::fake('uploads');
        $png = UploadedFile::fake()->image('a.png', 1600, 800)->getContent();
        Http::fake(['photos.test/*' => Http::response($png)]);
        $row = fn (string $id, string $title, string $variant, array $price, int $stock, array $extra = []) => $extra + [
            'id' => $id, 'title' => $title, 'variantName' => $variant, 'price' => $price, 'stock' => $stock, 'categoryId' => 'c1', 'images' => [],
        ];
        $photo = 'https://photos.test/'.bin2hex(random_bytes(8)).'?alt=media';
        $rows = [
            $row('1|a', "ខ្សែក\u{200B} 9768 ", 'មាស', ['regular' => 2, 'mrp' => 3.5], 5, ['images' => [['url' => $photo, 'position' => 0]]]),
            $row('1|b', 'ខ្សែក 9768', 'ប្រាក់', ['regular' => 2], -1),
            $row('2|a', 'ខ្សែក បុរាណ', '', ['regular' => 4], 0, ['categoryId' => 'gone']),
        ];
        $file = tempnam(sys_get_temp_dir(), 'zob');
        $write = function () use (&$rows, $file) {
            file_put_contents($file, json_encode(['products' => $rows, 'categories' => [['oId' => 'c1', 'name' => 'ខ្សែក', 'position' => 0], ['oId' => 'c2', 'name' => 'ទទេ', 'position' => 1]]]));
        };
        $write();

        $this->artisan('shop:import-zobaze', ['source' => $file])->assertSuccessful();
        $this->assertSame(['ខ្សែក'], Category::pluck('name')->all());
        $gold = Product::firstWhere('source_id', '1|a');
        $this->assertSame(['ខ្សែក 9768 – មាស', 3.5, 2.0, 5], [$gold->name, $gold->price, $gold->sale_price, $gold->stock]);
        $silver = Product::firstWhere('source_id', '1|b');
        $this->assertSame([0, 'ប្រាក់', 'ខ្សែក 9768'], [$silver->stock, $silver->variant, $silver->title()]);
        $this->assertNotNull($silver->group_id);
        $this->assertSame($silver->group_id, $gold->group_id);
        $this->assertNull(Product::firstWhere('source_id', '2|a')->group_id);
        $this->assertEqualsCanonicalizing(['9768-1', '9768-2'], Product::where('name', 'like', '%9768%')->pluck('sku')->all());
        $this->assertMatchesRegularExpression('#^/uploads/products/[A-Za-z0-9]+\.jpg$#', $gold->images[0]);
        $this->assertSame([1200, 600], array_slice(getimagesizefromstring(Storage::disk('uploads')->get(substr($gold->images[0], 9))), 0, 2));

        Storage::disk('uploads')->assertExists('thumbs/'.basename($gold->images[0]));

        $rows[0]['stock'] = 2;
        $rows[0]['price'] = ['regular' => 6];
        $write();
        $this->artisan('shop:import-zobaze', ['source' => $file])->assertSuccessful();
        $this->assertSame(5, $gold->refresh()->stock);
        $this->artisan('shop:import-zobaze', ['source' => $file, '--update' => true])->assertSuccessful();
        $this->assertSame([2, 6.0, null, 3], [$gold->refresh()->stock, $gold->price, $gold->sale_price, Product::count()]);

        unlink($file);
        unlink(storage_path('app/zobaze/originals/'.basename($gold->images[0], '.jpg')));
    }
}
