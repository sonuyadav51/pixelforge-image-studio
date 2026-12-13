<?php

namespace App\Console\Commands;

use App\Actions\RefreshGeneration;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeError;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Webhooks can be lost. Every minute, ask Pixelforge about generations that have been
 * queued or processing for a while without news, so every generation still reaches its
 * final state and cost.
 */
#[Signature('pixelforge:poll {--after=90 : Seconds without news before we ask}')]
#[Description('Fetch the latest state of generations that have not heard from Pixelforge for a while')]
class PollStuckGenerations extends Command
{
    public function handle(RefreshGeneration $refresh): int
    {
        $quietSince = now()->subSeconds((int) $this->option('after'));

        $generations = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<', $quietSince)
            ->oldest('updated_at')
            ->limit(30) // stay well inside the 60 requests per minute limit
            ->get();

        foreach ($generations as $generation) {
            try {
                $updated = $refresh->handle($generation);
                $this->line("{$generation->uuid}: {$updated->status->value}");
            } catch (PixelforgeError $error) {
                $this->warn("{$generation->uuid}: {$error->errorCode}");
                if ($error->errorCode === 'rate_limit_exceeded') {
                    break;
                }
                $generation->touch(); // try the others first next time
            }
        }

        return self::SUCCESS;
    }
}
