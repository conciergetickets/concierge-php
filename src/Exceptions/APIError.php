<?php

declare(strict_types=1);

namespace Concierge\Exceptions;

/** Base error for any non-2xx response or transport failure. */
class APIError extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly mixed $body = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** @internal */
    public static function fromResponse(int $status, mixed $body, array $headers = []): self
    {
        $msg = is_array($body) && isset($body['error']) ? (string) $body['error'] : "HTTP $status";
        $code = is_array($body) && isset($body['code']) ? (string) $body['code'] : null;
        return match (true) {
            $status === 401 => new AuthenticationError($msg, $status, $code, $body),
            $status === 403 => new PermissionError($msg, $status, $code, $body),
            $status === 404 => new NotFoundError($msg, $status, $code, $body),
            $status === 429 => new RateLimitError($msg, $status, $code, $body, null, isset($headers['retry-after']) ? (float) $headers['retry-after'] : null),
            default => new self($msg, $status, $code, $body),
        };
    }
}
