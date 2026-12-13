<?php

use App\Billing\Ledger;
use App\Enums\LedgerType;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
| Feature tests boot the app and use a fresh database for every test.
| Unit tests are plain PHP: no app, no database.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // Tests never reach the internet: any HTTP call without an Http::fake() fails loudly.
        Http::preventStrayRequests();
        // Image copies are tested on their own (StoreGenerationImageTest), not inside every webhook test.
        Queue::fake([StoreGenerationImage::class]);
    })
    ->in('Feature');

const TEST_WEBHOOK_SECRET = 'whsec_test_secret';

/**
 * A user with $5 of credit and a generation whose maximum estimate is already held,
 * as it is right after the user clicks Generate.
 *
 * @param  array<string, mixed>  $state
 */
function heldGeneration(array $state = [], ?string $pixelforgeId = null): Generation
{
    $user = User::factory()->create();
    app(Ledger::class)->addCredit($user, 5_000_000_000, LedgerType::Welcome, 'Test credit');

    $generation = Generation::factory()->for($user)->queued($pixelforgeId)->create($state);
    app(Ledger::class)->hold($generation);

    return $generation;
}

/**
 * A Pixelforge generation object for one of our generations, as the API or a webhook sends it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function pixelforgeObject(Generation $generation, string $status, array $overrides = []): array
{
    $succeeded = $status === 'succeeded';

    return array_replace([
        'id' => $generation->pixelforge_id ?? 'gen_'.Str::upper(Str::random(26)),
        'object' => 'generation',
        'status' => $status,
        'prompt' => $generation->prompt,
        'size' => $generation->size,
        'quality' => $generation->quality,
        'reference_images' => $generation->reference_images,
        'metadata' => ['generation_uuid' => $generation->uuid, 'user_id' => (string) $generation->user_id],
        'image_url' => $succeeded ? 'https://pixelforge.promptedit.dev/images/x.png?expires=1&signature=abc' : null,
        'image_url_expires_at' => $succeeded ? '2026-12-14T10:00:20Z' : null,
        // 12 x 5.00 + 0 + 1100 x 40.00 + 1000 x 12.50 per 1M = $0.056560 provider cost.
        'usage' => $succeeded ? [
            'input_text_tokens' => 12,
            'input_image_tokens' => 0,
            'output_tokens' => 1100,
            'reasoning_tokens' => 1000,
            'total_tokens' => 2112,
        ] : null,
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'error' => $status === 'failed' ? ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'] : null,
        'created_at' => '2026-12-13T10:00:00Z',
        'started_at' => in_array($status, ['processing', 'succeeded', 'failed'], true) ? '2026-12-13T10:00:03Z' : null,
        'completed_at' => in_array($status, ['succeeded', 'failed'], true) ? '2026-12-13T10:00:20Z' : null,
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $object
 * @return array<string, mixed>
 */
function webhookEvent(array $object, ?string $type = null, ?string $eventId = null): array
{
    return [
        'id' => $eventId ?? 'evt_'.Str::upper(Str::random(26)),
        'object' => 'event',
        'type' => $type ?? 'generation.'.$object['status'],
        'created_at' => '2026-12-13T10:00:20Z',
        'data' => ['object' => $object],
    ];
}

/**
 * POST an event to our webhook endpoint, signed like Pixelforge signs it.
 *
 * @param  array<string, mixed>  $event
 */
function postWebhook(array $event, ?string $secret = TEST_WEBHOOK_SECRET, ?int $timestamp = null, ?string $body = null): TestResponse
{
    config(['pixelforge.webhook_secret' => TEST_WEBHOOK_SECRET]);

    $body ??= (string) json_encode($event);
    $timestamp ??= time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, (string) $secret);

    return test()->call('POST', '/webhooks/pixelforge', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '1',
        'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], content: $body);
}

/**
 * Answer GET /v1/pricing with the published price list.
 */
function fakePricing(): void
{
    Http::fake([
        'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(
            json_decode((string) file_get_contents(__DIR__.'/Fixtures/pricing.json'), true),
        ),
    ]);
}

/**
 * A verified user with credit (default $2).
 */
function userWithCredit(int $nanodollars = 2_000_000_000): User
{
    $user = User::factory()->create();
    app(Ledger::class)->addCredit($user, $nanodollars, LedgerType::Purchase, 'Test');

    return $user;
}
