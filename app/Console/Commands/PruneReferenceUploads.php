<?php

namespace App\Console\Commands;

use App\Models\ReferenceUpload;
use App\Support\PixelforgeLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes uploaded reference images that were never used in a generation, after a day,
 * so abandoned uploads do not pile up in the bucket.
 */
#[Signature('pixelforge:prune-uploads')]
#[Description('Delete uploaded reference images never used in a generation')]
class PruneReferenceUploads extends Command
{
    public function handle(): int
    {
        $hours = (int) config('pixelforge.reference_uploads.unused_retention_hours');
        $deleted = 0;

        ReferenceUpload::query()
            ->whereNull('used_at')
            ->where('created_at', '<', now()->subHours($hours))
            ->each(function (ReferenceUpload $upload) use (&$deleted): void {
                Storage::disk($upload->disk)->delete($upload->path);
                $upload->delete();
                $deleted++;
            });

        PixelforgeLog::info('reference.pruned', ['deleted' => $deleted]);
        $this->info("Deleted {$deleted} unused upload(s).");

        return self::SUCCESS;
    }
}
