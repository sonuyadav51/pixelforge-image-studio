<?php

use App\Http\Controllers\Webhooks\PixelforgeWebhookController;
use App\Http\Middleware\VerifyPixelforgeSignature;
use Illuminate\Support\Facades\Route;

// Outside the "web" middleware group: no session, no CSRF token (Pixelforge cannot send one).
Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)
    ->middleware(['throttle:webhooks', VerifyPixelforgeSignature::class])
    ->name('webhooks.pixelforge');
