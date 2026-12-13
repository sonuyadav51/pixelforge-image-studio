<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $disk
 * @property string $path
 * @property string $url
 * @property string $mime_type
 * @property int $width
 * @property int $height
 * @property int $bytes
 * @property string $sha256
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable $created_at
 */
#[Guarded(['id'])]
class ReferenceUpload extends Model
{
    protected function casts(): array
    {
        return ['used_at' => 'datetime', 'width' => 'integer', 'height' => 'integer', 'bytes' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
