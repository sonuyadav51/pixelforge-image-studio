<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Support\PixelforgeLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Copies a succeeded generation's PNG from Pixelforge to our own storage, because Pixelforge's
 * signed links stop working 24 hours after the image completes.
 *
 * Safe to run twice (skips when already stored), retried with backoff, and it only downloads
 * from the Pixelforge host, so a forged image_url can never make our server fetch other URLs.
 */
class StoreGenerationImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public const MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(public Generation $generation) {}

    public function handle(): void
    {
        $generation = $this->generation->fresh();

        if ($generation === null || $generation->image_path !== null || $generation->image_url === null) {
            return;
        }

        if (! self::isPixelforgeUrl($generation->image_url)) {
            PixelforgeLog::warning('image.refused_host', ['generation' => $generation->uuid]);

            return;
        }

        // No redirects (they could lead off the Pixelforge host) and a streamed body we stop reading
        // at the size limit, so a huge response cannot fill memory.
        $response = Http::timeout(30)->connectTimeout(5)
            ->withOptions(['allow_redirects' => false, 'stream' => true])
            ->get($generation->image_url);

        if (! $response->successful()) {
            throw new RuntimeException("Image download failed with HTTP {$response->status()}");
        }

        $body = self::readAtMost($response->toPsrResponse()->getBody(), self::MAX_BYTES + 1);
        if (strlen($body) > self::MAX_BYTES || ! str_starts_with($body, "\x89PNG\r\n\x1a\n")) {
            PixelforgeLog::warning('image.rejected', ['generation' => $generation->uuid, 'bytes' => strlen($body)]);

            return;
        }

        $path = "generations/{$generation->uuid}.png";
        Storage::disk('local')->put($path, $body);
        $generation->forceFill(['image_path' => $path])->save();

        PixelforgeLog::info('image.stored', ['generation' => $generation->uuid, 'bytes' => strlen($body)]);
    }

    private static function readAtMost(StreamInterface $stream, int $limit): string
    {
        $body = '';
        while (! $stream->eof() && strlen($body) < $limit) {
            $body .= $stream->read(min(8192, $limit - strlen($body)));
        }

        return $body;
    }

    public static function isPixelforgeUrl(string $url): bool
    {
        $allowed = parse_url((string) config('pixelforge.base_url'), PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https' && parse_url($url, PHP_URL_HOST) === $allowed;
    }
}
