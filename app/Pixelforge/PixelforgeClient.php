<?php

namespace App\Pixelforge;

use App\Pricing\PricingTable;
use App\Support\PixelforgeLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Thin HTTP client for the Pixelforge API. Turns every error into a PixelforgeError.
 * Retrying is the caller's job (see SubmitGeneration), so this class never retries.
 */
class PixelforgeClient
{
    public function pricing(): PricingTable
    {
        try {
            /** @var array{rates: array<string, string>, tokens: array<string, mixed>} $pricing */
            $pricing = Cache::remember('pixelforge.pricing', config('pixelforge.pricing_cache_seconds'), function (): array {
                return $this->send('GET /pricing', fn (PendingRequest $http) => $http->get('/pricing'));
            });
        } catch (PixelforgeError $error) {
            throw new PricingUnavailable('Pixelforge pricing is unavailable: '.$error->errorCode, previous: $error);
        }

        return PricingTable::fromApi($pricing);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed> The generation object.
     */
    public function createGeneration(array $parameters, string $idempotencyKey): array
    {
        return $this->send('POST /generations', fn (PendingRequest $http) => $http
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->post('/generations', $parameters));
    }

    /**
     * @return array<string, mixed> The generation object.
     */
    public function getGeneration(string $id): array
    {
        return $this->send('GET /generations/{id}', fn (PendingRequest $http) => $http->get('/generations/'.urlencode($id)));
    }

    /**
     * What Pixelforge billed this API key per UTC day (the day each generation completed).
     *
     * @return list<array{date: string, generations: int, cost_usd: string}>
     */
    public function usage(string $startDate, string $endDate): array
    {
        $response = $this->send('GET /usage', fn (PendingRequest $http) => $http->get('/usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));

        return array_values(array_map(fn (array $day): array => [
            'date' => (string) $day['date'],
            'generations' => (int) $day['generations'],
            'cost_usd' => (string) $day['cost_usd'],
        ], (array) ($response['data'] ?? [])));
    }

    /**
     * @param  string  $endpoint  For the log, e.g. "POST /generations". Never contains secrets.
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(string $endpoint, callable $request): array
    {
        $http = Http::baseUrl((string) config('pixelforge.base_url'))
            ->withToken((string) config('pixelforge.api_key'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(20);

        $this->reserveRequest($endpoint);
        $started = hrtime(true);

        try {
            $response = $request($http);
        } catch (ConnectionException $e) {
            PixelforgeLog::warning('pixelforge.api', ['endpoint' => $endpoint, 'error_code' => 'connection_error', 'duration_ms' => self::since($started)]);

            throw new PixelforgeError('connection_error', 'Could not reach Pixelforge: '.$e->getMessage());
        }

        $log = [
            'endpoint' => $endpoint,
            'status' => $response->status(),
            'duration_ms' => self::since($started),
            'rate_limit_remaining' => $response->header('X-RateLimit-Remaining') ?: null,
        ];

        if ($response->successful()) {
            PixelforgeLog::info('pixelforge.api', [...$log, 'idempotent_replayed' => $response->header('Idempotent-Replayed') === 'true']);

            return (array) $response->json();
        }

        PixelforgeLog::warning('pixelforge.api', [...$log, 'error_code' => $response->json('error.code'), 'retry_after' => $response->header('Retry-After') ?: null]);

        $retryAfter = $response->header('Retry-After');

        throw new PixelforgeError(
            errorCode: $response->json('error.code') ?? ($response->serverError() ? 'server_error' : 'http_'.$response->status()),
            message: $response->json('error.message') ?? 'Pixelforge returned HTTP '.$response->status(),
            httpStatus: $response->status(),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    /**
     * Stay under Pixelforge's 60 requests per minute for the whole account, across all users and
     * workers, instead of learning about it from 429s. Background reads get a smaller share.
     *
     * @throws PixelforgeError local_rate_limited (retryable: nothing was sent, nothing was created)
     */
    private function reserveRequest(string $endpoint): void
    {
        $buckets = ['pixelforge:requests' => (int) config('pixelforge.app_requests_per_minute')];
        if (str_starts_with($endpoint, 'GET') && $endpoint !== 'GET /pricing') {
            $buckets['pixelforge:background-requests'] = (int) config('pixelforge.background_requests_per_minute');
        }

        foreach ($buckets as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                PixelforgeLog::warning('pixelforge.local_rate_limited', ['endpoint' => $endpoint, 'bucket' => $key]);

                throw new PixelforgeError('local_rate_limited', 'Pausing to stay inside the Pixelforge request limit.', 429, RateLimiter::availableIn($key));
            }
        }

        foreach (array_keys($buckets) as $key) {
            RateLimiter::hit($key, 60);
        }
    }

    private static function since(int $started): int
    {
        return intdiv(hrtime(true) - $started, 1_000_000);
    }
}
