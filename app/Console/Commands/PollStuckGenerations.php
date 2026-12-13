<?php

namespace App\Console\Commands;

use App\Actions\RefreshGeneration;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeError;
use App\Support\PixelforgeLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * The safety net, every minute:
 *  - Queued or processing with no news for a while: ask Pixelforge (webhooks can be lost).
 *  - Pending with no activity for a while: the submit job was lost, so queue it again
 *    (safe: it reuses the same Idempotency-Key).
 * One broken row never stops the others, and a row that keeps failing (for example a 404)
 * is skipped after a few tries so it cannot eat the request budget.
 */
#[Signature('pixelforge:poll {--after=90 : Seconds without news before we ask}')]
#[Description('Fetch the latest state of quiet generations and resubmit lost ones')]
class PollStuckGenerations extends Command
{
    public const MAX_POLL_FAILURES = 10;

    public const PENDING_STALE_MINUTES = 10;

    public function handle(RefreshGeneration $refresh): int
    {
        $this->resubmitLostPending();

        $generations = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('pixelforge_id')
            ->where('poll_failures', '<', self::MAX_POLL_FAILURES)
            ->where('updated_at', '<', now()->subSeconds((int) $this->option('after')))
            ->oldest('updated_at')
            ->limit(20) // stays well inside the app-wide request budget
            ->get();

        foreach ($generations as $generation) {
            try {
                $updated = $refresh->handle($generation);
                if ($updated->poll_failures > 0) {
                    $updated->forceFill(['poll_failures' => 0])->saveQuietly();
                }
                $this->line("{$generation->uuid}: {$updated->status->value}");
            } catch (PixelforgeError $error) {
                if (in_array($error->errorCode, ['rate_limit_exceeded', 'local_rate_limited'], true)) {
                    break; // try again next minute
                }
                $this->recordFailure($generation, $error->errorCode);
            } catch (Throwable $error) {
                $this->recordFailure($generation, class_basename($error).': '.$error->getMessage());
            }
        }

        return self::SUCCESS;
    }

    private function resubmitLostPending(): void
    {
        Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->where('updated_at', '<', now()->subMinutes(self::PENDING_STALE_MINUTES))
            ->limit(10)
            ->get()
            ->each(function (Generation $generation): void {
                PixelforgeLog::warning('generation.resubmitted', ['generation' => $generation->uuid]);
                $generation->touch();
                SubmitGeneration::dispatch($generation);
            });
    }

    private function recordFailure(Generation $generation, string $reason): void
    {
        $generation->increment('poll_failures');
        $failures = $generation->poll_failures;

        $context = ['generation' => $generation->uuid, 'reason' => $reason, 'failures' => $failures];
        $failures >= self::MAX_POLL_FAILURES
            ? PixelforgeLog::error('poll.gave_up', $context)
            : PixelforgeLog::warning('poll.failed', $context);

        $this->warn("{$generation->uuid}: {$reason}");
    }
}
