<?php

namespace App\Actions;

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PixelforgeClient;
use App\Pricing\Estimator;
use App\Support\Nanodollars;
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

        $generation = DB::transaction(function () use ($user, $prompt, $size, $quality, $referenceImages, $estimate): Generation {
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
        });

        // Dispatched after the transaction, so the worker always finds the saved row.
        SubmitGeneration::dispatch($generation);

        return $generation;
    }
}
