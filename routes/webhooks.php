<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\Webhooks\PixelforgeWebhookController;
use App\Http\Middleware\VerifyPixelforgeSignature;
use Illuminate\Support\Facades\Route;

// Outside the "web" middleware group: no session, no CSRF token (Pixelforge cannot send one).
Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)
    ->middleware(['throttle:webhooks', VerifyPixelforgeSignature::class])
    ->name('webhooks.pixelforge');

// Deep health check (database, cache, storage) for deploys and the uptime monitor. No session.
Route::get('/health', HealthController::class)->middleware('throttle:60,1')->name('health');
