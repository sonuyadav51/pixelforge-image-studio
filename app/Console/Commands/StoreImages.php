<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues a copy of every succeeded image we have not stored yet and whose Pixelforge link still works.
 * Runs hourly as a safety net; also used once to backfill images made before storing existed.
 */
#[Signature('pixelforge:store-images')]
#[Description('Copy succeeded images from Pixelforge to our storage before their links expire')]
class StoreImages extends Command
{
    public function handle(): int
    {
        $generations = Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereNull('image_path')
            ->whereNotNull('image_url')
            ->where('image_url_expires_at', '>', now())
            ->get();

        $generations->each(fn (Generation $generation) => StoreGenerationImage::dispatch($generation));
        $this->info("Queued {$generations->count()} image(s).");

        return self::SUCCESS;
    }
}
