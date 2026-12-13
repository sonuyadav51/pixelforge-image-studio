<?php

use App\Enums\GenerationStatus;
use App\Models\CreditLedgerEntry;
use Illuminate\Support\Facades\Http;

it('finishes a generation whose webhooks never arrived', function () {
    $generation = heldGeneration(pixelforgeId: 'gen_LOST');
    $generation->forceFill(['updated_at' => now()->subMinutes(5)])->saveQuietly();
    Http::fake(['https://pixelforge.promptedit.dev/v1/generations/gen_LOST' => Http::response(pixelforgeObject($generation, 'succeeded'))]);

    $this->artisan('pixelforge:poll')->assertSuccessful();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->fresh()->charged)->toBe(70_700_000);
});

it('leaves generations alone that heard from Pixelforge recently', function () {
    heldGeneration(pixelforgeId: 'gen_FRESH');
    Http::fake();

    $this->artisan('pixelforge:poll')->assertSuccessful();

    Http::assertNothingSent();
});

it('reaches the same cost as the webhook when both arrive', function () {
    $generation = heldGeneration(pixelforgeId: 'gen_BOTH');
    $generation->forceFill(['updated_at' => now()->subMinutes(5)])->saveQuietly();
    $object = pixelforgeObject($generation, 'succeeded');
    Http::fake(['*/generations/gen_BOTH' => Http::response($object)]);

    $this->artisan('pixelforge:poll')->assertSuccessful();
    postWebhook(webhookEvent($object))->assertOk();

    expect($generation->fresh()->charged)->toBe(70_700_000)
        ->and(CreditLedgerEntry::where('generation_id', $generation->id)->where('type', 'charge')->count())->toBe(1);
});
