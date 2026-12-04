<?php

use App\Http\Middleware\RecordPageView;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render terminates HTTPS at its load balancer and forwards plain HTTP.
        $middleware->trustProxies(at: '*');

        // PayGate and FedaPay post payment notifications from their own servers.
        $middleware->validateCsrfTokens(except: ['paygate/callback', 'fedapay/webhook']);

        // Storefront page views for the admin Analytics page.
        $middleware->web(append: [RecordPageView::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
