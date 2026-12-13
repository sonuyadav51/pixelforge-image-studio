<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property int|null $generation_id
 * @property int|null $delivery_attempt
 * @property array<string, mixed> $payload
 */
#[Guarded(['id'])]
class WebhookEvent extends Model
{
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
