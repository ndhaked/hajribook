<?php

namespace App\Http\Api;

use App\Exceptions\ApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** The envelope every app API response uses (API.md §1.1). */
class ApiResponse
{
    public static function ok(mixed $data = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data === [] ? new \stdClass : $data], $status, [], JSON_UNESCAPED_UNICODE);
    }

    public static function error(string $code, string $message, int $status, array $extra = []): JsonResponse
    {
        return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message] + $extra], $status, [], JSON_UNESCAPED_UNICODE);
    }

    /** Turns any exception thrown under /v1 into the error envelope. */
    public static function fromException(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ApiException => self::error($e->errorCode, $e->getMessage(), $e->status, $e->extra),
            $e instanceof ValidationException => self::error('VALIDATION_FAILED', $e->getMessage(), 400, ['fields' => $e->errors()]),
            $e instanceof AuthenticationException => self::error('TOKEN_EXPIRED', 'Access token is missing, expired or invalid.', 401),
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => self::error('NOT_FOUND', 'Not found.', 404),
            $e instanceof ThrottleRequestsException => self::error('RATE_LIMITED', 'Too many requests.', 429, [
                'retryAfter' => (int) ($e->getHeaders()['Retry-After'] ?? 60),
            ]),
            $e instanceof HttpExceptionInterface => self::error(match ($e->getStatusCode()) {
                403 => 'FORBIDDEN',
                405 => 'METHOD_NOT_ALLOWED',
                413 => 'FILE_TOO_LARGE',
                415 => 'UNSUPPORTED_TYPE',
                default => 'HTTP_ERROR',
            }, $e->getMessage() ?: 'Request failed.', $e->getStatusCode()),
            default => self::error('SERVER_ERROR', config('app.debug') ? $e->getMessage() : 'Something went wrong.', 500),
        };
    }
}
