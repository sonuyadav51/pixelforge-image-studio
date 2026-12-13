<?php

namespace App\Http\Middleware;

use App\Support\PixelforgeLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anyone can POST to our webhook URL, so every request must carry a valid signature.
 *
 * Header: Pixelforge-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">
 * keyed with the signing secret of our API key.
 */
class VerifyPixelforgeSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isValid($request)) {
            PixelforgeLog::warning('webhook.rejected_signature', ['ip' => $request->ip(), 'event_id' => $request->header('Pixelforge-Event-Id')]);

            return response()->json(['error' => 'Invalid Pixelforge signature.'], 400);
        }

        return $next($request);
    }

    private function isValid(Request $request): bool
    {
        $secret = (string) config('pixelforge.webhook_secret');
        $parts = $this->parseHeader((string) $request->header('Pixelforge-Signature'));

        if ($secret === '' || ! isset($parts['t'], $parts['v1']) || ! ctype_digit($parts['t'])) {
            return false;
        }

        // Old timestamps are rejected to stop someone replaying a captured request.
        if (abs(time() - (int) $parts['t']) > config('pixelforge.webhook_tolerance')) {
            return false;
        }

        // Sign the raw body exactly as received, before any JSON decoding.
        $expected = hash_hmac('sha256', $parts['t'].'.'.$request->getContent(), $secret);

        // Constant-time comparison, so timing does not leak the signature.
        return hash_equals($expected, $parts['v1']);
    }

    /**
     * @return array<string, string>
     */
    private function parseHeader(string $header): array
    {
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        return $parts;
    }
}
