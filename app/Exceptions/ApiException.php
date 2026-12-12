<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An app API error (API.md §1.1, §1.2). Rendered as
 * { "success": false, "error": { "code", "message", ...extra } } with the given HTTP status.
 */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function make(string $code, string $message, int $status, array $extra = []): self
    {
        return new self($code, $message, $status, $extra);
    }

    /** VALIDATION_FAILED with per-field messages, e.g. field('otp', 'Wrong code'). */
    public static function field(string $field, string $message, string $code = 'VALIDATION_FAILED', int $status = 400, array $extra = []): self
    {
        return new self($code, $message, $status, ['fields' => [$field => [$message]]] + $extra);
    }

    public static function tokenExpired(): self
    {
        return new self('TOKEN_EXPIRED', 'Access token is missing, expired or invalid.', 401);
    }

    public static function forbidden(string $message = 'Not allowed.'): self
    {
        return new self('FORBIDDEN', $message, 403);
    }

    public static function rateLimited(int $retryAfter): self
    {
        return new self('RATE_LIMITED', 'Too many requests.', 429, ['retryAfter' => max(1, $retryAfter)]);
    }
}
