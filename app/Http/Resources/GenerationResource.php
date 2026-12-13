<?php

namespace App\Http\Resources;

use App\Models\Generation;
use App\Support\Nanodollars;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A generation as the History page shows it. Every amount is sent twice: a short
 * display value and the exact 9-decimal value (shown on hover).
 *
 * @mixin Generation
 */
class GenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images,
            'estimated_min' => Nanodollars::toMoney($this->estimated_min_charge),
            'estimated_max' => Nanodollars::toMoney($this->estimated_max_charge),
            'charged' => Nanodollars::toMoney($this->charged),
            'provider_cost' => Nanodollars::toMoney($this->provider_cost),
            'tokens' => $this->output_tokens === null ? null : [
                'input_text' => $this->input_text_tokens,
                'input_image' => $this->input_image_tokens,
                'output' => $this->output_tokens,
                'reasoning' => $this->reasoning_tokens,
            ],
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'retry_reason' => $this->retry_reason,
            'next_retry_at' => $this->next_retry_at?->toIso8601String(),
            // Always our own URL: it serves our stored copy, or redirects to Pixelforge while its link works.
            'image_url' => $this->hasViewableImage() ? route('generations.image', $this->id) : null,
            'download_url' => $this->hasViewableImage() ? route('generations.image', [$this->id, 'download' => 1]) : null,
            'image_stored' => $this->image_path !== null,
            'image_expired' => $this->image_url !== null && $this->imageHasExpired(),
            'pixelforge_id' => $this->pixelforge_id,
            'created_at' => $this->created_at->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
