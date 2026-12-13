<?php

namespace App\Enums;

/**
 * Where a generation is in its life.
 *
 * Pending is ours: saved, not yet accepted by Pixelforge (being submitted or waiting to
 * retry). The rest mirror Pixelforge. Statuses only move forward, by rank, and
 * succeeded and failed are final: a late or repeated event can never move one back.
 */
enum GenerationStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function rank(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    public function isFinal(): bool
    {
        return $this->rank() === 3;
    }

    public function canMoveTo(self $next): bool
    {
        return ! $this->isFinal() && $next->rank() > $this->rank();
    }
}
