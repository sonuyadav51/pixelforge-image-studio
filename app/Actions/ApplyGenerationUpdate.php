<?php

namespace App\Actions;

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Pricing\CostCalculator;
use App\Pricing\Markup;
use App\Pricing\Rates;
use App\Pricing\TokenUsage;
use App\Support\Nanodollars;
use App\Support\PixelforgeLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The one place that changes a generation's status, and the only place that charges.
 *
 * Used by webhooks, by the submit job (with the create response), by polling and by the
 * refresh button, so they can never disagree. Rules:
 *  1. Go by the status in the generation object, not the event name.
 *  2. Statuses only move forward; succeeded and failed are final.
 *  3. Charge only on the move into succeeded, inside a transaction with the row locked,
 *     so two deliveries at the same moment cannot both charge.
 */
final readonly class ApplyGenerationUpdate
{
    public function __construct(
        private CostCalculator $calculator,
        private Markup $markup,
        private Ledger $ledger,
    ) {}

    /**
     * @param  array<string, mixed>  $object  A Pixelforge generation object.
     */
    public function handle(Generation $generation, array $object): Generation
    {
        return DB::transaction(function () use ($generation, $object): Generation {
            $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            $next = GenerationStatus::from($object['status']);

            // We gave up on the submit (it timed out) but Pixelforge did create it: a signed event
            // with our uuid proves it, so bring it back instead of leaving a billed image "free".
            if ($locked->status === GenerationStatus::Failed && $locked->pixelforge_id === null && $next !== GenerationStatus::Failed) {
                PixelforgeLog::warning('generation.revived', ['generation' => $locked->uuid, 'previous_error' => $locked->error_code, 'to' => $next->value]);
                $locked->forceFill([
                    'status' => GenerationStatus::Pending,
                    'error_code' => null,
                    'error_message' => null,
                    'provider_cost' => null,
                    'charged' => null,
                    'completed_at' => null,
                ]);
            }

            // Fill in what we learn when Pixelforge accepts it, whatever order events come in.
            $locked->pixelforge_id ??= $object['id'];
            $locked->rates ??= $object['rates'] ?? null;
            $locked->provider_created_at ??= self::time($object['created_at'] ?? null);
            $locked->started_at ??= self::time($object['started_at'] ?? null);
            $locked->last_checked_at = now();

            if ($locked->status->canMoveTo($next)) {
                PixelforgeLog::info('generation.status', ['generation' => $locked->uuid, 'from' => $locked->status->value, 'to' => $next->value]);
                $locked->status = $next;
                $locked->retry_reason = null;
                $locked->next_retry_at = null;

                match ($next) {
                    GenerationStatus::Succeeded => $this->succeed($locked, $object),
                    GenerationStatus::Failed => $this->fail($locked, $object['error']['code'] ?? 'unknown', self::providerFailureMessage($object['error'] ?? []), $object['completed_at'] ?? null),
                    default => null,
                };
            } elseif ($locked->status === GenerationStatus::Succeeded && $next === GenerationStatus::Succeeded) {
                // Already settled. A newer object may carry a fresh image link; never touch money.
                $locked->image_url = $object['image_url'] ?? $locked->image_url;
                $locked->image_url_expires_at = self::time($object['image_url_expires_at'] ?? null) ?? $locked->image_url_expires_at;
            }

            $locked->save();

            return $locked;
        });
    }

    /**
     * Fail a generation that Pixelforge never accepted (rejected prompt, gave up retrying).
     */
    public function failBeforeAcceptance(Generation $generation, string $code, string $message): Generation
    {
        return DB::transaction(function () use ($generation, $code, $message): Generation {
            $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            // Only a generation Pixelforge has not accepted. Once it is queued or processing,
            // only Pixelforge's own events may finish it.
            if ($locked->status === GenerationStatus::Pending) {
                $locked->status = GenerationStatus::Failed;
                $locked->retry_reason = null;
                $locked->next_retry_at = null;
                $this->fail($locked, $code, $message, null);
                $locked->save();
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function succeed(Generation $generation, array $object): void
    {
        $usage = TokenUsage::fromApi($object['usage']);
        // The rates fixed on this generation when it was created, never today's prices.
        $rates = Rates::fromApi($object['rates'] ?? $generation->rates ?? []);

        $providerCost = $this->calculator->providerCost($usage, $rates);
        $charge = $this->markup->userCharge($providerCost);

        $generation->forceFill([
            'rates' => $rates->toArray(),
            'input_text_tokens' => $usage->inputText,
            'input_image_tokens' => $usage->inputImage,
            'output_tokens' => $usage->output,
            'reasoning_tokens' => $usage->reasoning,
            'provider_cost' => $providerCost,
            'charged' => $charge,
            'image_url' => $object['image_url'] ?? null,
            'image_url_expires_at' => self::time($object['image_url_expires_at'] ?? null),
            'completed_at' => self::time($object['completed_at'] ?? null) ?? now(),
        ]);

        $this->ledger->settle($generation, $charge);

        // Keep our own copy of the image, once this transaction has committed.
        StoreGenerationImage::dispatch($generation)->afterCommit();

        PixelforgeLog::info('generation.charged', [
            'generation' => $generation->uuid,
            'user_id' => $generation->user_id,
            'tokens' => (array) $usage,
            'provider_cost_usd' => Nanodollars::toDollars($providerCost),
            'charged_usd' => Nanodollars::toDollars($charge),
            'held_usd' => Nanodollars::toDollars($generation->estimated_max_charge),
        ]);
    }

    private function fail(Generation $generation, string $code, string $message, ?string $completedAt): void
    {
        $generation->forceFill([
            'error_code' => $code,
            'error_message' => $message,
            'provider_cost' => 0,
            'charged' => 0,
            'completed_at' => self::time($completedAt) ?? now(),
        ]);

        PixelforgeLog::info('generation.failed_free', ['generation' => $generation->uuid, 'error_code' => $code]);
        $this->ledger->releaseHold($generation);
    }

    /**
     * Our own words for a failure reported by Pixelforge ("our side" in their message means theirs).
     *
     * @param  array<string, mixed>  $error
     */
    private static function providerFailureMessage(array $error): string
    {
        return match ($error['code'] ?? null) {
            'generation_failed' => 'Pixelforge could not make an image from this prompt. You were not charged. Try rewording it.',
            'internal_error' => 'Pixelforge had an internal error while making this image. You were not charged. Trying again usually works.',
            default => 'Pixelforge could not finish this image. You were not charged. Please try again.',
        };
    }

    private static function time(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : Date::parse($value)->toImmutable();
    }
}
