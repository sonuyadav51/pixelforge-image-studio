<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property int $estimated_min_charge
 * @property int $estimated_max_charge
 * @property array<string, string>|null $rates
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property int|null $provider_cost
 * @property int|null $charged
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $submit_attempts
 * @property bool $submit_outcome_unknown
 * @property int $poll_failures
 * @property string|null $retry_reason
 * @property CarbonImmutable|null $next_retry_at
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $image_path
 * @property CarbonImmutable|null $provider_created_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
#[Guarded(['id'])]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'estimated_min_charge' => 'integer',
            'estimated_max_charge' => 'integer',
            'provider_cost' => 'integer',
            'charged' => 'integer',
            'submit_outcome_unknown' => 'boolean',
            'poll_failures' => 'integer',
            'next_retry_at' => 'datetime',
            'image_url_expires_at' => 'datetime',
            'provider_created_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        // Include anonymised (soft deleted) users: their money records stay in reports.
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * Find the generation a Pixelforge generation object belongs to: by Pixelforge's id, or by
     * our uuid in metadata when the webhook beat our submit request back.
     *
     * @param  array<string, mixed>  $object
     */
    public static function findForPixelforgeObject(array $object): ?self
    {
        $uuid = $object['metadata']['generation_uuid'] ?? null;

        return self::query()
            ->where('pixelforge_id', $object['id'] ?? '')
            ->when($uuid, fn ($query) => $query->orWhere('uuid', $uuid))
            ->first();
    }

    /**
     * True when there is no way left to show the image: no copy of ours and Pixelforge's link expired.
     */
    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inProgress(Builder $query): void
    {
        $query->whereIn('status', GenerationStatus::active());
    }

    public function imageHasExpired(): bool
    {
        return $this->image_path === null
            && $this->image_url_expires_at !== null
            && $this->image_url_expires_at->isPast();
    }

    public function hasViewableImage(): bool
    {
        return $this->image_path !== null || ($this->image_url !== null && ! $this->imageHasExpired());
    }
}
