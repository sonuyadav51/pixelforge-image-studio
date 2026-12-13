<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->logFile = storage_path('logs/pixelforge-test.log');
    File::delete($this->logFile);
    config([
        'logging.channels.pixelforge_test' => ['driver' => 'single', 'path' => $this->logFile],
        'pixelforge.log_channel' => 'pixelforge_test',
    ]);
});

afterEach(fn () => File::delete($this->logFile));

it('logs the webhook, the status change and the exact charge', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded'), eventId: 'evt_LOGGED'))->assertOk();
    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded'), eventId: 'evt_LOGGED'))->assertOk();

    $log = File::get($this->logFile);
    expect($log)
        ->toContain('webhook.received')
        ->toContain('"result":"applied"')
        ->toContain('"result":"duplicate"')
        ->toContain('generation.status')
        ->toContain('generation.charged')
        ->toContain('"charged_usd":"0.070700000"')
        ->toContain('"provider_cost_usd":"0.056560000"')
        ->not->toContain(TEST_WEBHOOK_SECRET);
});

it('logs rejected webhook signatures', function () {
    $generation = heldGeneration();

    postWebhook(webhookEvent(pixelforgeObject($generation, 'succeeded')), secret: 'whsec_wrong')->assertStatus(400);

    expect(File::get($this->logFile))->toContain('webhook.rejected_signature');
});

it('gives every response a request id', function () {
    $first = $this->get('/login')->assertHeader('X-Request-Id')->headers->get('X-Request-Id');
    $second = $this->get('/login')->headers->get('X-Request-Id');

    expect($first)->not->toBe($second)->and($first)->toMatch('/^[0-9a-f-]{36}$/');
});
