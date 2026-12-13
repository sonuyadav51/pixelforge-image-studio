<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Pixelforge\PixelforgeError;
use App\Pixelforge\PricingUnavailable;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // In production the server's main Caddy terminates TLS and proxies to this app on localhost.
        $middleware->trustProxies(at: '127.0.0.1');
        // Outside local and tests, only answer for the exact APP_URL host, no subdomains (no Host
        // header injection in password reset links or redirects).
        $middleware->trustHosts(subdomains: false);

        // A request id on every request, log line and queued job.
        $middleware->prepend(AssignRequestId::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
            'throttle:web',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Pixelforge unreachable while validating or pricing: explain instead of a 500 page.
        // No price list: we must not price or send anything. Say so clearly instead of a 500 page.
        $exceptions->render(function (PricingUnavailable $error, Request $request) {
            $message = 'We cannot load Pixelforge\'s prices right now, so we cannot price or send images. Nothing was charged. Please try again in a minute.';

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message, 'code' => 'pricing_unavailable'], 503);
            }

            Inertia\Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back();
        });

        $exceptions->render(function (PixelforgeError $error, Request $request) {
            $message = 'Pixelforge is not responding right now, so we cannot price or send images. Nothing was charged. Please try again in a minute.';

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message, 'code' => $error->errorCode], 503);
            }

            Inertia\Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back();
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
