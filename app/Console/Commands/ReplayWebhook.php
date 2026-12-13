<?php

namespace App\Console\Commands;

use App\Models\WebhookEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Re-sends a stored webhook event to a webhook URL, freshly signed, to check that a
 * duplicate is acknowledged and ignored. With --new-id it pretends to be a different
 * event carrying the same generation state (out of order or repeated state).
 */
#[Signature('pixelforge:replay {event_id} {--url= : Defaults to this app\'s webhook route} {--new-id : Send it under a new event id}')]
#[Description('Re-send a stored Pixelforge webhook event with a fresh signature')]
class ReplayWebhook extends Command
{
    public function handle(): int
    {
        $event = WebhookEvent::query()->where('event_id', $this->argument('event_id'))->firstOrFail();
        $payload = $event->payload;

        if ($this->option('new-id')) {
            $payload['id'] = 'evt_replay_'.bin2hex(random_bytes(8));
        }

        $body = (string) json_encode($payload);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", (string) config('pixelforge.webhook_secret'));

        $response = Http::withBody($body, 'application/json')
            ->withHeaders([
                'Pixelforge-Event-Id' => $payload['id'],
                'Pixelforge-Event-Type' => $payload['type'],
                'Pixelforge-Signature' => "t={$timestamp},v1={$signature}",
            ])
            ->post($this->option('url') ?: route('webhooks.pixelforge'));

        $this->line("HTTP {$response->status()}: {$response->body()}");

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }
}
