<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Deep health check for deploys and uptime monitoring: unlike /up it proves the app can reach the
 * database, the cache and its storage. Returns 503 with the failing part, and no secrets.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => fn () => DB::select('select 1'),
            'cache' => function (): void {
                Cache::put('health-check', $value = bin2hex(random_bytes(4)), 30);
                throw_unless(Cache::get('health-check') === $value, \RuntimeException::class, 'cache read back failed');
            },
            'storage' => function (): void {
                Storage::disk('local')->put('health-check.txt', 'ok');
                throw_unless(Storage::disk('local')->get('health-check.txt') === 'ok', \RuntimeException::class, 'storage read back failed');
            },
        ];

        $results = [];
        foreach ($checks as $name => $check) {
            try {
                $check();
                $results[$name] = 'ok';
            } catch (Throwable) {
                $results[$name] = 'failed';
            }
        }

        $healthy = ! in_array('failed', $results, true);

        return response()->json(['status' => $healthy ? 'ok' : 'failed', 'checks' => $results], $healthy ? 200 : 503);
    }
}
