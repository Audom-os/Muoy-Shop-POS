<?php

use App\Http\Controllers\Admin\CatalogueController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\KhqrController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\PushController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SaleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ServiceWorkerController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SpaController;
use App\Http\Controllers\TelegramController;
use App\Http\Middleware\SharedAnswer;
use App\Http\Middleware\TellOthers;
use Illuminate\Support\Facades\Route;

/*
 * The JSON API lives here, not in routes/api.php, because the Vue app is on
 * the same domain and signs in with the normal Laravel session + CSRF cookie.
 */
// Without «web», for the same reason as the photos below.
Route::get('api/live', LiveController::class)->withoutMiddleware('web');

Route::prefix('api')->group(function () {
    // Customer website (public). What is the same for everybody comes from the CDN, so a visitor does not wake the server.
    Route::withoutMiddleware('web')->middleware(SharedAnswer::class.':600')->group(function () {
        Route::get('shop', [ShopController::class, 'shop']);
        Route::get('shop/products', [ShopController::class, 'products']);
        Route::get('shop/products/{product}', [ShopController::class, 'product'])->whereNumber('product');
    });
    Route::get('shop/cart', [OrderController::class, 'cart']);
    Route::post('shop/orders', [OrderController::class, 'store'])->middleware('throttle:5,1,orders');
    Route::post('shop/discount', [OrderController::class, 'discount'])->middleware('throttle:20,1,discount');
    Route::get('shop/orders/{key}', [OrderController::class, 'show'])->whereUuid('key')->middleware('throttle:240,1,order-status'); // phones of many customers can share one address
    Route::get('shop/orders/{key}/khqr', [OrderController::class, 'khqr'])->whereUuid('key')->middleware('throttle:60,1,order-khqr');

    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('me', [AuthController::class, 'me']);

    // Shop management (sign-in required)
    Route::middleware('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::put('account', [AuthController::class, 'updateAccount']);
        Route::post('account/telegram', [TelegramController::class, 'link'])->middleware('throttle:10,1,telegram-link');
        Route::delete('account/telegram', [TelegramController::class, 'unlink']);

        Route::prefix('admin')->middleware(TellOthers::class)->group(function () {
            // Every account: what is needed to sell
            Route::get('shop', [ShopController::class, 'shop']); // as it is now, not from the CDN
            Route::get('catalogue', CatalogueController::class);
            Route::get('products', [ProductController::class, 'index']);
            Route::get('customers/match', [CustomerController::class, 'match']);
            Route::apiResource('customers', CustomerController::class)->only('index', 'store');
            Route::post('sales/{sale}/pay', [SaleController::class, 'pay']);
            Route::apiResource('sales', SaleController::class)->only('index', 'show', 'store');
            Route::get('khqr', KhqrController::class);
            Route::get('khqr/payment', [KhqrController::class, 'payment']);
            Route::get('orders', [AdminOrderController::class, 'index']);
            Route::get('orders/waiting', [AdminOrderController::class, 'waiting']);
            Route::get('orders/pulse', [AdminOrderController::class, 'pulse']);
            Route::post('orders/seen', [AdminOrderController::class, 'seen'])->withoutMiddleware(TellOthers::class); // says it itself
            Route::get('orders/{order}', [AdminOrderController::class, 'show'])->where('order', 'ORD-\d+|\d+');
            Route::get('orders/{order}/khqr', [AdminOrderController::class, 'khqr'])->whereNumber('order');
            Route::post('orders/{order}/accept', [AdminOrderController::class, 'accept']);
            Route::post('orders/{order}/cancel', [AdminOrderController::class, 'cancel']);

            Route::withoutMiddleware(TellOthers::class)->prefix('push')->group(function () {
                Route::get('/', [PushController::class, 'keys']);
                Route::post('/', [PushController::class, 'keep'])->middleware('throttle:30,1,push');
                Route::delete('/', [PushController::class, 'forget']);
            });

            // Staff accounts need the permission ticked in «អ្នកប្រើប្រាស់»
            Route::middleware('allow:reports')->group(function () {
                Route::get('dashboard', [ReportController::class, 'dashboard']);
                Route::get('reports', [ReportController::class, 'show']);
                Route::get('reports/product', [ReportController::class, 'product']);
                Route::get('reports/export', [ReportController::class, 'export']);
            });
            Route::middleware('allow:products')->group(function () {
                Route::post('uploads', [ProductController::class, 'upload'])->withoutMiddleware(TellOthers::class);
                Route::get('inventory/export', [InventoryController::class, 'export']);
                Route::post('inventory/preview', [InventoryController::class, 'preview'])->middleware('throttle:20,1,inventory')->withoutMiddleware(TellOthers::class);
                Route::post('inventory/import', [InventoryController::class, 'import'])->middleware('throttle:20,1,inventory');
                Route::apiResource('products', ProductController::class)->except('index');
                Route::put('products/{product}/promotion', [ProductController::class, 'promote']);
                Route::get('promotions/{promotion}/categories', [PromotionController::class, 'categories']);
                Route::put('promotions/{promotion}/products', [PromotionController::class, 'products']);
                Route::apiResource('promotions', PromotionController::class)->except('show');
                Route::delete('categories/{category}/promotion', [PromotionController::class, 'clear']);
                Route::apiResource('categories', CategoryController::class)->except('show');
            });
            Route::middleware('allow:stock')->group(function () {
                Route::get('stock-movements', [ProductController::class, 'movements']);
                Route::post('products/{product}/stock', [ProductController::class, 'stock']);
            });
            Route::apiResource('expenses', ExpenseController::class)->except('show')->middleware('allow:expenses');
            Route::put('sales/{sale}/payment-method', [SaleController::class, 'changePaymentMethod'])->middleware('allow:payment_edit');
            Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel'])->middleware('allow:sales_cancel');
            Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware('allow:customers_edit');
            Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->middleware('allow:customers_delete');
            Route::put('settings', [SettingController::class, 'update'])->middleware('allow:settings');
            Route::middleware('allow:settings')->withoutMiddleware(TellOthers::class)->prefix('settings/push')->group(function () {
                Route::get('/', [PushController::class, 'show']);
                Route::post('/', [PushController::class, 'connect'])->middleware('throttle:10,1,push-connect');
                Route::post('test', [PushController::class, 'test'])->middleware('throttle:10,1,push-test');
                Route::delete('/', [PushController::class, 'disconnect']);
            });

            // Owners only
            Route::apiResource('users', UserController::class)->except('show')->middleware('owner');
        });
    });

    // Telegram's own server calls this one, with a secret instead of a session.
    Route::post('telegram', [TelegramController::class, 'webhook'])->withoutMiddleware('web');

    Route::any('{any}', fn () => abort(404))->where('any', '.*');
});

// Without «web»: a photo sent with a session cookie could not be kept by browsers and the CDN.
Route::get('uploads/{path}', PhotoController::class)->withoutMiddleware('web')
    ->where('path', '(products|thumbs|small)/[A-Za-z0-9]+\.(jpg|jpeg|png|webp)');

Route::get('sw.js', ServiceWorkerController::class)->withoutMiddleware('web');

// The page itself is the same for everybody; the key for sending forms comes with the first answer of the API (resources/js/api.js).
Route::withoutMiddleware('web')->middleware(SharedAnswer::class.':600')->group(function () {
    Route::get('product/{product}', [SpaController::class, 'product'])->whereNumber('product');
    Route::get('{any?}', [SpaController::class, 'index'])->where('any', '.*');
});
