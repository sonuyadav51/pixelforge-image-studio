<?php

namespace App\Pixelforge;

use App\Pricing\PricingTable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP client for the Pixelforge API. Turns every error into a PixelforgeError.
 * Retrying is the caller's job (see SubmitGeneration), so this class never retries.
 */
class PixelforgeClient
{
    public function pricing(): PricingTable
    {
        /** @var array{rates: array<string, string>, tokens: array<string, mixed>} $pricing */
        $pricing = Cache::remember('pixelforge.pricing', config('pixelforge.pricing_cache_seconds'), function (): array {
            return $this->send(fn (PendingRequest $http) => $http->get('/pricing'));
        });

        return PricingTable::fromApi($pricing);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed> The generation object.
     */
    public function createGeneration(array $parameters, string $idempotencyKey): array
    {
        return $this->send(fn (PendingRequest $http) => $http
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->post('/generations', $parameters));
    }

    /**
     * @return array<string, mixed> The generation object.
     */
    public function getGeneration(string $id): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/generations/'.urlencode($id)));
    }

    /**
     * What Pixelforge billed this API key per UTC day (the day each generation completed).
     *
     * @return list<array{date: string, generations: int, cost_usd: string}>
     */
    public function usage(string $startDate, string $endDate): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http->get('/usage', [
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
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(callable $request): array
    {
        $http = Http::baseUrl((string) config('pixelforge.base_url'))
            ->withToken((string) config('pixelforge.api_key'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(20);

        try {
            $response = $request($http);
        } catch (ConnectionException $e) {
            throw new PixelforgeError('connection_error', 'Could not reach Pixelforge: '.$e->getMessage());
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        $retryAfter = $response->header('Retry-After');

        throw new PixelforgeError(
            errorCode: $response->json('error.code') ?? ($response->serverError() ? 'server_error' : 'http_'.$response->status()),
            message: $response->json('error.message') ?? 'Pixelforge returned HTTP '.$response->status(),
            httpStatus: $response->status(),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }
}
