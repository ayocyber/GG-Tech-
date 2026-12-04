<?php

use App\Http\Controllers\AdminLocaleController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DemoPaymentController;
use App\Http\Controllers\FedaPayWebhookController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderConfirmationController;
use App\Http\Controllers\PayGateCallbackController;
use App\Http\Controllers\PaymentRetryController;
use App\Http\Controllers\PaymentReturnController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QuoteConfirmationController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StoreLocationController;
use App\Http\Controllers\WhatsAppClickController;
use App\Http\Middleware\SetDisplayCurrency;
use App\Http\Middleware\SetLocale;
use App\Support\LegacyLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('home', ['locale' => session('locale', config('app.locale'))]);
});

Route::get('/admin-language/{locale}', AdminLocaleController::class)->name('admin.locale');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::post('/analytics/whatsapp', WhatsAppClickController::class)
    ->middleware('throttle:30,1')
    ->name('analytics.whatsapp');

Route::post('/currency', CurrencyController::class)
    ->middleware('throttle:30,1')
    ->name('currency.switch');

Route::post('/paygate/callback', PayGateCallbackController::class)
    ->middleware('throttle:60,1')
    ->name('payments.callback');

Route::post('/fedapay/webhook', FedaPayWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('payments.fedapay.webhook');

Route::prefix('{locale}')
    ->whereIn('locale', SetLocale::SUPPORTED)
    ->middleware([SetLocale::class, SetDisplayCurrency::class])
    ->group(function () {
        Route::get('/', HomeController::class)->name('home');
        Route::get('/shop/{category:slug?}', ShopController::class)
            ->name('shop')
            ->missing(fn (Request $request) => LegacyLinks::redirectCategory($request));
        Route::get('/products/{product:slug}', [ProductController::class, 'show'])
            ->name('products.show')
            ->missing(fn (Request $request) => LegacyLinks::redirectProduct($request));
        Route::get('/cart', CartController::class)->name('cart');
        Route::get('/checkout', CheckoutController::class)->name('checkout');
        Route::get('/orders/{order:number}/thank-you', OrderConfirmationController::class)
            ->middleware('signed')
            ->name('orders.thanks');
        Route::get('/orders/{order:number}/payment/{key}/return', PaymentReturnController::class)->name('payments.return');
        Route::post('/orders/{order:number}/payment/{key}', PaymentRetryController::class)
            ->middleware('throttle:10,1')
            ->name('payments.retry');
        Route::get('/payments/demo/{order:number}/{key}', [DemoPaymentController::class, 'show'])->name('payments.demo');
        Route::post('/payments/demo/{order:number}/{key}', [DemoPaymentController::class, 'complete'])->name('payments.demo.complete');
        Route::get('/quote', QuoteController::class)->name('quote');
        Route::get('/quotes/{quoteRequest:number}/thank-you', QuoteConfirmationController::class)
            ->middleware('signed')
            ->name('quotes.thanks');
        Route::get('/store', StoreLocationController::class)->name('store');
    });
