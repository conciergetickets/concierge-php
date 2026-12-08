<?php

declare(strict_types=1);

namespace Concierge\Exceptions;

final class RateLimitError extends APIError
{
    public function __construct(
        string $message,
        int $status = 429,
        ?string $errorCode = null,
        mixed $body = null,
        ?\Throwable $previous = null,
        /** Seconds from the Retry-After header, if sent. */
        public readonly ?float $retryAfter = null,
    ) {
        parent::__construct($message, $status, $errorCode, $body, $previous);
    }
}
