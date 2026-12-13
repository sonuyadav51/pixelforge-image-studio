<?php

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Enums\LedgerType;
use App\Models\CreditLedgerEntry;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;

// Usage in pixelforgeObject(): provider cost $0.056560000, user charge $0.070700000.
const PROVIDER_COST = 56_560_000;
const CHARGE = 70_700_000;

function chargeRows(Generation $generation): int
{
    return CreditLedgerEntry::query()->where('generation_id', $generation->id)->where('type', LedgerType::Charge)->count();
}

it('records the exact cost when a generation succeeds', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk()->assertJson(['status' => 'applied']);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost)->toBe(PROVIDER_COST)
        ->and($generation->charged)->toBe(CHARGE)
        ->and($generation->output_tokens)->toBe(1100)
        ->and($generation->reasoning_tokens)->toBe(1000)
        ->and($generation->image_url)->not->toBeNull()
        ->and($generation->completed_at->toIso8601ZuluString())->toBe('2026-12-13T10:00:20Z')
        // $5 credit, hold released, actual charge taken.
        ->and(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000 - CHARGE);
});

it('records a duplicate delivery of the same event only once', function () {
    $generation = heldGeneration();
    $event = webhookEvent(pixelforgeObject($generation, 'succeeded'));

    postWebhook($event)->assertOk()->assertJson(['status' => 'applied']);
    postWebhook($event)->assertOk()->assertJson(['status' => 'duplicate']);
    postWebhook($event)->assertOk()->assertJson(['status' => 'duplicate']);

    expect(WebhookEvent::count())->toBe(1)
        ->and(chargeRows($generation))->toBe(1)
        ->and(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000 - CHARGE);
});

it('charges once even when two different events both say succeeded', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();
    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();

    expect(WebhookEvent::count())->toBe(2)
        ->and(chargeRows($generation))->toBe(1)
        ->and($generation->fresh()->charged)->toBe(CHARGE);
});

it('ignores a processing event that arrives after succeeded', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();
    postWebhook(webhookEvent(pixelforgeObject($generation, 'processing')))->assertOk();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->fresh()->charged)->toBe(CHARGE);
});

it('never turns a failed generation into a succeeded one', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'failed')))->assertOk();
    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and(chargeRows($generation))->toBe(0);
});

it('charges nothing for a failed generation and gives the hold back', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'failed', [
        'error' => ['code' => 'internal_error', 'message' => 'Something went wrong on our side while generating.'],
    ])))->assertOk();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->charged)->toBe(0)
        ->and($generation->provider_cost)->toBe(0)
        ->and($generation->error_code)->toBe('internal_error')
        ->and(chargeRows($generation))->toBe(0)
        ->and(app(Ledger::class)->balance($generation->user))->toBe(5_000_000_000);
});

it('matches an event that arrives before our submit request returned', function () {
    // Still pending: we do not know Pixelforge's id yet, only our uuid in metadata.
    $generation = heldGeneration(['status' => GenerationStatus::Pending, 'pixelforge_id' => null, 'rates' => null]);
    $object = pixelforgeObject($generation, 'succeeded', ['id' => 'gen_EARLY']);

    postWebhook(webhookEvent($object))->assertOk()->assertJson(['status' => 'applied']);

    $generation->refresh();
    expect($generation->pixelforge_id)->toBe('gen_EARLY')
        ->and($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->rates)->toBe($object['rates'])
        ->and($generation->charged)->toBe(CHARGE);
});

it('prices with the rates on the generation, not the current price list', function () {
    $generation = heldGeneration();
    $object = pixelforgeObject($generation, 'succeeded', ['rates' => [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '20.00',
        'reasoning_tokens' => '12.50',
    ]]);

    postWebhook(webhookEvent($object))->assertOk();

    // 12 x 5 + 1100 x 20 + 1000 x 12.50 = 34,560 per 1M = $0.034560.
    expect($generation->fresh()->provider_cost)->toBe(34_560_000)
        ->and($generation->fresh()->charged)->toBe(43_200_000);
});

it('moves forward through the statuses in order', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'processing')))->assertOk();
    expect($generation->fresh()->status)->toBe(GenerationStatus::Processing)
        ->and($generation->fresh()->started_at)->not->toBeNull();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();
    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded);
});

it('acknowledges an event for a generation we do not know', function () {
    $stranger = Generation::factory()->make(['pixelforge_id' => 'gen_OTHER', 'uuid' => 'not-ours']);

    postWebhook(webhookEvent(pixelforgeObject($stranger, 'succeeded')))
        ->assertOk()
        ->assertJson(['status' => 'unknown_generation']);
});

it('takes a fresh image link from a later object without charging again', function () {
    $generation = heldGeneration();
    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded', ['image_url' => 'https://pixelforge.promptedit.dev/images/fresh.png'])))->assertOk();

    expect($generation->fresh()->image_url)->toBe('https://pixelforge.promptedit.dev/images/fresh.png')
        ->and(chargeRows($generation))->toBe(1);
});

it('lets the database refuse a second charge even if the code tried', function () {
    $generation = heldGeneration();
    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')))->assertOk();

    app(Ledger::class)->settle($generation, CHARGE);
})->throws(UniqueConstraintViolationException::class);
