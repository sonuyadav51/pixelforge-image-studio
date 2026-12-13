<?php

namespace App\Actions;

use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;

/**
 * Asks Pixelforge for the latest state of a generation and applies it.
 * The safety net for webhooks that never arrive.
 */
final readonly class RefreshGeneration
{
    public function __construct(
        private PixelforgeClient $client,
        private ApplyGenerationUpdate $apply,
    ) {}

    public function handle(Generation $generation): Generation
    {
        // Nothing to ask: not accepted yet, or already final (a final state never changes).
        if ($generation->pixelforge_id === null || $generation->status->isFinal()) {
            return $generation;
        }

        return $this->apply->handle($generation, $this->client->getGeneration($generation->pixelforge_id));
    }
}
