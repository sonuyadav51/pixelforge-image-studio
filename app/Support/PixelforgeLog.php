<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * Structured log for everything that touches Pixelforge or money (storage/logs/pixelforge-*.log,
 * JSON lines). Every entry carries the request id from AssignRequestId, so one user action can be
 * followed through the web request, the queued job and the webhook. Never log API keys or secrets.
 */
final class PixelforgeLog
{
    public static function channel(): LoggerInterface
    {
        return Log::channel((string) config('pixelforge.log_channel'));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function info(string $event, array $context = []): void
    {
        self::channel()->info($event, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function warning(string $event, array $context = []): void
    {
        self::channel()->warning($event, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function error(string $event, array $context = []): void
    {
        self::channel()->error($event, $context);
    }
}
