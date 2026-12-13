<?php

namespace App\Jobs;

use App\Actions\ApplyGenerationUpdate;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeError;
use App\Support\PixelforgeLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends a pending generation to Pixelforge, retrying when Pixelforge says "not now".
 *
 * Every attempt sends the same Idempotency-Key (the generation's uuid), so even if a
 * response is lost after Pixelforge created the generation, a retry gets the same
 * generation back instead of creating (and billing) a second one.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    /** Give up after this many attempts when Pixelforge said "nothing was created" (overload, rate limit). */
    public const MAX_ATTEMPTS = 6;

    /**
     * After a timeout or a 5xx we cannot know whether Pixelforge created the generation, so we keep
     * retrying with the same Idempotency-Key (a replay returns the existing one and costs nothing)
     * for this long before giving up.
     */
    public const MAX_UNKNOWN_OUTCOME_MINUTES = 30;

    /** Errors after which Pixelforge may have created the generation. */
    private const AMBIGUOUS = ['connection_error', 'server_error'];

    /** Waiting for a free concurrency slot is normal; allow it for this long. */
    public const MAX_SLOT_WAIT_MINUTES = 15;

    public const UNCONFIRMED_MESSAGE = 'We could not confirm with Pixelforge whether this image was started. You were not charged. If Pixelforge did make it, it will appear here automatically.';

    /** We decide when to stop retrying ourselves (see mayRetry), so the queue never gives up first. */
    public int $tries = 0;

    /** Unexpected exceptions (bugs) still stop after a few tries; see failed(). */
    public int $maxExceptions = 3;

    public function __construct(public Generation $generation) {}

    public function handle(PixelforgeClient $client, ApplyGenerationUpdate $apply): void
    {
        $generation = $this->generation->fresh();

        // Already accepted (a webhook can arrive before our request returns) or already failed.
        if ($generation === null || $generation->status !== GenerationStatus::Pending) {
            return;
        }

        $generation->increment('submit_attempts');

        try {
            $object = $client->createGeneration($this->parameters($generation), $generation->uuid);
        } catch (PixelforgeError $error) {
            if (in_array($error->errorCode, self::AMBIGUOUS, true) && ! $generation->submit_outcome_unknown) {
                $generation->forceFill(['submit_outcome_unknown' => true])->save();
            }

            if ($error->isRetryable() && $this->mayRetry($generation, $error)) {
                $this->retryLater($generation, $error);

                return;
            }

            if (in_array($error->errorCode, ['invalid_api_key', 'idempotency_key_reused'], true)) {
                // Our bug or our configuration, never the user's fault: make it loud.
                PixelforgeLog::error('generation.configuration_error', ['generation' => $generation->uuid, 'error_code' => $error->errorCode]);
            }

            // If an earlier attempt may have reached Pixelforge, say so: a later webhook can still revive it.
            $code = $generation->submit_outcome_unknown ? 'submit_unconfirmed' : $error->errorCode;

            PixelforgeLog::warning('generation.submit_failed', ['generation' => $generation->uuid, 'error_code' => $code, 'attempts' => $generation->submit_attempts]);
            $apply->failBeforeAcceptance($generation, $code, $generation->submit_outcome_unknown ? self::UNCONFIRMED_MESSAGE : self::explain($error));

            return;
        }

        PixelforgeLog::info('generation.accepted', ['generation' => $generation->uuid, 'pixelforge_id' => $object['id'] ?? null, 'attempts' => $generation->submit_attempts]);
        $apply->handle($generation, $object);
    }

    /**
     * The job crashed for an unexpected reason: fail the generation so the user is not charged
     * and does not wait forever.
     */
    public function failed(?Throwable $exception): void
    {
        // failBeforeAcceptance only acts on rows Pixelforge has not accepted (still pending).
        app(ApplyGenerationUpdate::class)->failBeforeAcceptance(
            $this->generation,
            'submit_failed',
            'We could not send this to Pixelforge. You were not charged. Please try again.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function parameters(Generation $generation): array
    {
        return array_filter([
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images ?: null,
            'metadata' => [
                'generation_uuid' => $generation->uuid,
                'user_id' => (string) $generation->user_id,
            ],
        ], fn ($value) => $value !== null);
    }

    private function mayRetry(Generation $generation, PixelforgeError $error): bool
    {
        if ($generation->submit_outcome_unknown) {
            return $generation->created_at->diffInMinutes(now()) < self::MAX_UNKNOWN_OUTCOME_MINUTES;
        }

        // Waiting for a slot or for our own request budget is normal: limit it by time, not attempts.
        if (in_array($error->errorCode, ['concurrency_limit_exceeded', 'local_rate_limited'], true)) {
            return $generation->created_at->diffInMinutes(now()) < self::MAX_SLOT_WAIT_MINUTES;
        }

        return $generation->submit_attempts < self::MAX_ATTEMPTS;
    }

    private function retryLater(Generation $generation, PixelforgeError $error): void
    {
        // Respect Retry-After, back off further each time, and add jitter so queued
        // submits do not all retry in the same second.
        $backoff = min(2 ** $generation->submit_attempts, 60);
        $delay = max($error->retryAfter ?? 0, $backoff) + random_int(0, 3);

        $generation->update([
            'retry_reason' => self::retryReason($error),
            'next_retry_at' => now()->addSeconds($delay),
        ]);

        PixelforgeLog::info('generation.retry_scheduled', ['generation' => $generation->uuid, 'error_code' => $error->errorCode, 'attempt' => $generation->submit_attempts, 'delay_seconds' => $delay]);
        $this->release($delay);
    }

    private static function retryReason(PixelforgeError $error): string
    {
        return match ($error->errorCode) {
            'concurrency_limit_exceeded' => 'Waiting for a free slot. Pixelforge makes 3 images at a time.',
            'rate_limit_exceeded' => 'Pixelforge rate limit reached. Retrying shortly.',
            'overloaded' => 'Pixelforge is busy. Retrying shortly.',
            default => 'Could not reach Pixelforge. Retrying shortly.',
        };
    }

    /**
     * A message for the user: what happened, that they were not charged, what to do.
     */
    public static function explain(PixelforgeError $error): string
    {
        return match ($error->errorCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt under its content policy. You were not charged. Try different wording.',
            'daily_limit_exceeded' => 'The daily image limit has been reached. You were not charged. Please try again after midnight UTC.',
            'validation_failed' => 'Pixelforge did not accept these settings: '.$error->getMessage().' You were not charged.',
            'overloaded', 'rate_limit_exceeded', 'server_error', 'connection_error' => 'Pixelforge stayed busy after several retries. You were not charged. Please try again in a minute.',
            'concurrency_limit_exceeded' => 'No free slot opened up in time. You were not charged. Please try again.',
            default => 'We could not send this to Pixelforge. You were not charged. Please try again.',
        };
    }
}
