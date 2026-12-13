<?php

namespace App\Actions;

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\ReferenceUpload;
use App\Models\User;
use App\Pixelforge\PixelforgeClient;
use App\Pricing\Estimator;
use App\Support\Nanodollars;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Starts a generation: price it, save it as pending, hold the maximum, queue the submit.
 * Used by the Generate page and by the pixelforge:chaos command.
 */
final readonly class CreateGeneration
{
    public function __construct(
        private PixelforgeClient $pixelforge,
        private Estimator $estimator,
        private Ledger $ledger,
    ) {}

    /**
     * @param  list<string>  $referenceImages
     *
     * @throws ValidationException when the balance cannot cover the maximum.
     */
    public function handle(User $user, string $prompt, string $size, string $quality, array $referenceImages = []): Generation
    {
        // Priced on the server, from the live price list. Never trust a price from the browser.
        $estimate = $this->estimator->estimate($prompt, $size, $quality, count($referenceImages), $this->pixelforge->pricing());

        // The daily caps are counted and the new row created under one lock, so parallel requests
        // cannot all pass the check at once.
        $generation = Cache::lock('generation-caps', 10)->block(5, fn (): Generation => DB::transaction(function () use ($user, $prompt, $size, $quality, $referenceImages, $estimate): Generation {
            $this->ensureUnderDailyLimits($user);

            $generation = $user->generations()->create([
                'uuid' => (string) Str::uuid(),
                'status' => GenerationStatus::Pending,
                'prompt' => $prompt,
                'size' => $size,
                'quality' => $quality,
                'reference_images' => $referenceImages,
                'estimated_min_charge' => $estimate->minCharge,
                'estimated_max_charge' => $estimate->maxCharge,
            ]);

            if (! $this->ledger->hold($generation)) {
                throw ValidationException::withMessages([
                    'balance' => 'Your balance is too low for this image (up to '.Nanodollars::format($estimate->maxCharge).'). Buy credits or pick a cheaper size or quality.',
                ]);
            }

            return $generation;
        }));

        // Uploaded reference images that are now part of a generation are kept (not pruned).
        ReferenceUpload::query()->where('user_id', $user->id)->whereIn('url', $referenceImages)->whereNull('used_at')->update(['used_at' => now()]);

        // Dispatched after the transaction, so the worker always finds the saved row.
        SubmitGeneration::dispatch($generation);

        return $generation;
    }

    /**
     * Pixelforge allows 500 generations per UTC day for the whole account. Each user gets a share,
     * and the app as a whole stops below 500 so nobody can use it all up.
     *
     * @throws ValidationException
     */
    private function ensureUnderDailyLimits(User $user): void
    {
        $since = now('UTC')->startOfDay();
        $userLimit = (int) config('pixelforge.user_daily_limit');
        $appLimit = (int) config('pixelforge.app_daily_limit');

        if ($user->generations()->where('created_at', '>=', $since)->count() >= $userLimit) {
            throw ValidationException::withMessages([
                'daily_limit' => "You have reached today's limit of {$userLimit} images. Nothing was charged. The limit resets at midnight UTC.",
            ]);
        }

        if (Generation::query()->where('created_at', '>=', $since)->count() >= $appLimit) {
            throw ValidationException::withMessages([
                'daily_limit' => 'This demo has reached its image limit for today. Nothing was charged. Please try again after midnight UTC.',
            ]);
        }
    }
}
