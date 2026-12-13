<?php

use App\Enums\GenerationStatus;
use App\Models\WebhookEvent;

it('accepts a correctly signed event', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'processing')))->assertOk();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Processing);
});

it('rejects an event signed with the wrong secret', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')), secret: 'whsec_attacker')->assertStatus(400);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and(WebhookEvent::count())->toBe(0);
});

it('rejects an event whose body was changed after signing', function () {
    $generation = heldGeneration();
    $event = webhookEvent(pixelforgeObject($generation, 'succeeded'));
    $signedBody = (string) json_encode($event);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$signedBody, TEST_WEBHOOK_SECRET);
    config(['pixelforge.webhook_secret' => TEST_WEBHOOK_SECRET]);

    $tampered = str_replace('"output_tokens":1100', '"output_tokens":1', $signedBody);

    $this->call('POST', '/webhooks/pixelforge', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], content: $tampered)->assertStatus(400);

    expect($generation->fresh()->charged)->toBeNull();
});

it('rejects a replayed event with an old timestamp', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')), timestamp: time() - 301)->assertStatus(400);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued);
});

it('rejects a request without a signature header', function () {
    config(['pixelforge.webhook_secret' => TEST_WEBHOOK_SECRET]);

    $this->postJson('/webhooks/pixelforge', ['id' => 'evt_1', 'type' => 'ping'])->assertStatus(400);
});

it('rejects everything when no signing secret is configured', function () {
    $generation = heldGeneration();
    $event = webhookEvent(pixelforgeObject($generation, 'processing'));
    config(['pixelforge.webhook_secret' => '']);
    $timestamp = time();
    $body = (string) json_encode($event);

    $this->call('POST', '/webhooks/pixelforge', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1=".hash_hmac('sha256', $timestamp.'.'.$body, ''),
    ], content: $body)->assertStatus(400);
});

it('does not need a CSRF token', function () {
    postWebhook(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => []])
        ->assertOk()
        ->assertJson(['status' => 'ignored']);
});
