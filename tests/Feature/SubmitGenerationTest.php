<?php

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const CREATE_URL = 'https://pixelforge.promptedit.dev/v1/generations';

function pendingGeneration(): Generation
{
    return heldGeneration(['status' => GenerationStatus::Pending, 'pixelforge_id' => null, 'rates' => null]);
}

function runSubmit(Generation $generation): void
{
    app()->call([new SubmitGeneration($generation), 'handle']);
}

/**
 * @return array{0: array<string, mixed>, 1: int, 2: array<string, string>}
 */
function apiError(string $code, int $status, ?int $retryAfter = null): array
{
    return [
        ['error' => ['type' => 'error', 'code' => $code, 'message' => "Pixelforge says {$code}."]],
        $status,
        $retryAfter ? ['Retry-After' => (string) $retryAfter] : [],
    ];
}

it('submits with our uuid as the Idempotency-Key and in metadata', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::response(pixelforgeObject($generation, 'queued', ['id' => 'gen_NEW']), 202)]);

    runSubmit($generation);

    Http::assertSent(fn (Request $request) => $request->url() === CREATE_URL
        && $request->header('Idempotency-Key')[0] === $generation->uuid
        && $request['metadata']['generation_uuid'] === $generation->uuid
        && $request['prompt'] === $generation->prompt
        && ! isset($request['reference_images']));

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->pixelforge_id)->toBe('gen_NEW')
        ->and($generation->rates)->toHaveKey('output_tokens', '40.00');
});

it('waits for Retry-After when rate limited, then retries with the same key', function () {
    $this->freezeSecond(); // whole seconds, like the database column, so the wait is exact
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::sequence()
        ->push(...apiError('rate_limit_exceeded', 429, retryAfter: 20))
        ->push(pixelforgeObject($generation, 'queued', ['id' => 'gen_LATER']), 202)]);

    runSubmit($generation);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->retry_reason)->toContain('rate limit')
        ->and(now()->diffInSeconds($generation->next_retry_at))->toBeGreaterThanOrEqual(20)->toBeLessThanOrEqual(23);

    runSubmit($generation);

    $keys = Http::recorded()->map(fn ($pair) => $pair[0]->header('Idempotency-Key')[0])->unique();
    expect($keys->all())->toBe([$generation->uuid])
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Queued);
});

it('retries an overloaded response and creates only one generation', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::sequence()
        ->push(...apiError('overloaded', 503, retryAfter: 2))
        ->push(...apiError('overloaded', 503, retryAfter: 2))
        ->push(pixelforgeObject($generation, 'queued', ['id' => 'gen_ONE']), 202)]);

    runSubmit($generation);
    runSubmit($generation);
    runSubmit($generation);

    expect($generation->fresh()->pixelforge_id)->toBe('gen_ONE')
        ->and($generation->fresh()->submit_attempts)->toBe(3);
});

it('waits for a free slot when the concurrency limit is reached', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::response(...apiError('concurrency_limit_exceeded', 429, retryAfter: 5))]);

    foreach (range(1, 10) as $attempt) {
        runSubmit($generation);
    }

    // Still waiting, not failed: slot waits are limited by time, not by attempts.
    expect($generation->fresh()->status)->toBe(GenerationStatus::Pending)
        ->and($generation->fresh()->retry_reason)->toContain('free slot');
});

it('gives up after a few attempts and charges nothing', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::response(...apiError('overloaded', 503, retryAfter: 2))]);

    foreach (range(1, SubmitGeneration::MAX_ATTEMPTS) as $attempt) {
        runSubmit($generation);
    }

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->charged)->toBe(0)
        ->and($generation->error_message)->toContain('not charged')
        ->and(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000);
    Http::assertSentCount(SubmitGeneration::MAX_ATTEMPTS);
});

it('does not retry a prompt rejected by the content policy', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::response(...apiError('content_policy_violation', 400))]);

    runSubmit($generation);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('content_policy_violation')
        ->and($generation->error_message)->toContain('content policy')
        ->and(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000);
    Http::assertSentCount(1);
});

it('stops when the daily limit is used up', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::response(...apiError('daily_limit_exceeded', 429))]);

    runSubmit($generation);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->fresh()->error_message)->toContain('midnight UTC');
});

it('retries when the connection drops', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::sequence()
        ->pushFailedConnection()
        ->push(pixelforgeObject($generation, 'queued', ['id' => 'gen_AFTER_TIMEOUT']), 202)]);

    runSubmit($generation);
    expect($generation->fresh()->status)->toBe(GenerationStatus::Pending);

    runSubmit($generation);
    expect($generation->fresh()->pixelforge_id)->toBe('gen_AFTER_TIMEOUT');
});

it('does nothing if a webhook already moved the generation on', function () {
    $generation = heldGeneration(); // already queued
    Http::fake();

    runSubmit($generation);

    Http::assertNothingSent();
});

it('applies a replayed response whose status has moved on', function () {
    $generation = pendingGeneration();
    Http::fake([CREATE_URL => Http::response(
        pixelforgeObject($generation, 'succeeded', ['id' => 'gen_REPLAY']), 202, ['Idempotent-Replayed' => 'true'],
    )]);

    runSubmit($generation);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->fresh()->charged)->toBe(70_700_000);
});

it('fails the generation for free if the job crashes', function () {
    $generation = pendingGeneration();

    (new SubmitGeneration($generation))->failed(new RuntimeException('boom'));

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000);
});
