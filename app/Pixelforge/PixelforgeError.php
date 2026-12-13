<?php

namespace App\Pixelforge;

use RuntimeException;

/**
 * Any error from the Pixelforge API, with its code (we branch on code, as the docs advise).
 */
final class PixelforgeError extends RuntimeException
{
    /** Codes that mean "nothing was created, try the same request again later". */
    private const RETRYABLE = ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded', 'server_error', 'connection_error', 'local_rate_limited'];

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 0,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE, true);
    }
}
