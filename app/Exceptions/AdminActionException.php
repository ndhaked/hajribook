<?php

namespace App\Exceptions;

use RuntimeException;

/** An admin action that broke a rule. $errorCode is the API error code (ADMIN_PANEL.md §9.0). */
class AdminActionException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }

    public static function invalidState(string $message): self
    {
        return new self('INVALID_STATE', $message, 409);
    }

    public static function forbidden(): self
    {
        return new self('ADMIN_FORBIDDEN', 'Only an admin can do this.', 403);
    }

    public static function validation(string $message): self
    {
        return new self('VALIDATION_FAILED', $message, 400);
    }
}
