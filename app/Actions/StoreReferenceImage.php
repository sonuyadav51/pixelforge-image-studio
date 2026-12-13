<?php

namespace App\Actions;

use App\Models\ReferenceUpload;
use App\Models\User;
use App\Support\PixelforgeLog;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores an uploaded reference image safely, on R2 in production.
 *
 * The request has already checked the type and size (see ReferenceImageRequest). Here we:
 *  1. read the real image header (not the file name or the browser's claim) and refuse anything
 *     that is not a PNG, JPEG or WebP within the pixel limits, before decoding it;
 *  2. decode and re-encode it with GD: this drops EXIF and other metadata (GPS position, camera,
 *     comments) and anything hidden after or inside the image data, so a file that is both an
 *     image and a script (a polyglot) comes out as a plain image;
 *  3. store it under a random name with a fixed content type, and record it against its owner.
 */
final class StoreReferenceImage
{
    private const TYPES = [
        IMAGETYPE_PNG => ['mime' => 'image/png', 'extension' => 'png'],
        IMAGETYPE_JPEG => ['mime' => 'image/jpeg', 'extension' => 'jpg'],
        IMAGETYPE_WEBP => ['mime' => 'image/webp', 'extension' => 'webp'],
    ];

    public function handle(User $user, UploadedFile $file): ReferenceUpload
    {
        $this->ensureUnderDailyLimit($user);

        $info = @getimagesize($file->getRealPath());
        $type = self::TYPES[$info[2] ?? 0] ?? null;
        $max = (int) config('pixelforge.reference_uploads.max_pixels');
        $min = (int) config('pixelforge.reference_uploads.min_pixels');

        if ($info === false || $type === null) {
            throw ValidationException::withMessages(['file' => 'This file is not a PNG, JPEG or WebP image.']);
        }

        [$width, $height] = $info;
        if ($width < $min || $height < $min || $width > $max || $height > $max) {
            throw ValidationException::withMessages(['file' => "Images must be between {$min} and {$max} pixels on each side."]);
        }

        $bytes = $this->reencode($file->getRealPath(), $info[2]);
        $uuid = (string) Str::uuid();
        $path = 'reference-images/'.now()->format('Y/m').'/'.$uuid.'.'.$type['extension'];
        $disk = (string) config('pixelforge.reference_uploads.disk');

        Storage::disk($disk)->put($path, $bytes, [
            'ContentType' => $type['mime'],
            'CacheControl' => 'public, max-age=31536000, immutable',
            'ContentDisposition' => 'inline',
        ]);

        $upload = ReferenceUpload::create([
            'uuid' => $uuid,
            'user_id' => $user->id,
            'disk' => $disk,
            'path' => $path,
            'url' => Storage::disk($disk)->url($path),
            'mime_type' => $type['mime'],
            'width' => $width,
            'height' => $height,
            'bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ]);

        PixelforgeLog::info('reference.uploaded', ['upload' => $uuid, 'user_id' => $user->id, 'bytes' => strlen($bytes), 'width' => $width, 'height' => $height]);

        return $upload;
    }

    /**
     * Decode and encode again, keeping only pixels. Throws a validation error for broken images.
     */
    private function reencode(string $path, int $imageType): string
    {
        $image = match ($imageType) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['file' => 'This image could not be read. Try saving it again as PNG or JPEG.']);
        }

        ob_start();
        match ($imageType) {
            IMAGETYPE_PNG => (function () use ($image): void {
                imagesavealpha($image, true);
                imagepng($image, null, 6);
            })(),
            IMAGETYPE_JPEG => imagejpeg($image, null, 88),
            IMAGETYPE_WEBP => imagewebp($image, null, 88),
        };
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function ensureUnderDailyLimit(User $user): void
    {
        $limit = (int) config('pixelforge.reference_uploads.per_user_per_day');
        $today = ReferenceUpload::query()->where('user_id', $user->id)->where('created_at', '>=', now('UTC')->startOfDay())->count();

        if ($today >= $limit) {
            throw ValidationException::withMessages(['file' => "You can upload {$limit} reference images a day. Try again tomorrow, or paste a link instead."]);
        }
    }
}
