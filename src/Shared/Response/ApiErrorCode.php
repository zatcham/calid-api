<?php

declare(strict_types=1);

namespace App\Shared\Response;

enum ApiErrorCode: string
{
    case VALIDATION_ERROR = 'VALIDATION_ERROR';
    case NOT_FOUND = 'NOT_FOUND';
    case UNAUTHORIZED = 'UNAUTHORIZED';
    case FORBIDDEN = 'FORBIDDEN';
    case RATE_LIMITED = 'RATE_LIMITED';
    case INTERNAL_ERROR = 'INTERNAL_ERROR';
    case BAD_REQUEST = 'BAD_REQUEST';
    case CONFLICT = 'CONFLICT';
    case INVALID_INPUT = 'INVALID_INPUT';
    case RESOURCE_LOCKED = 'RESOURCE_LOCKED';
    case SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    public function getDefaultMessage(): string
    {
        return match($this) {
            self::VALIDATION_ERROR => 'Validation failed',
            self::NOT_FOUND => 'Resource not found',
            self::UNAUTHORIZED => 'Authentication required',
            self::FORBIDDEN => 'Access denied',
            self::RATE_LIMITED => 'Rate limit exceeded',
            self::INTERNAL_ERROR => 'An internal error occurred',
            self::BAD_REQUEST => 'Bad request',
            self::CONFLICT => 'Resource conflict',
            self::INVALID_INPUT => 'Invalid input provided',
            self::RESOURCE_LOCKED => 'Resource is locked',
            self::SERVICE_UNAVAILABLE => 'Service temporarily unavailable',
        };
    }

    public function getDefaultHttpStatus(): int
    {
        return match($this) {
            self::VALIDATION_ERROR => 422,
            self::NOT_FOUND => 404,
            self::UNAUTHORIZED => 401,
            self::FORBIDDEN => 403,
            self::RATE_LIMITED => 429,
            self::INTERNAL_ERROR => 500,
            self::BAD_REQUEST => 400,
            self::CONFLICT => 409,
            self::INVALID_INPUT => 400,
            self::RESOURCE_LOCKED => 423,
            self::SERVICE_UNAVAILABLE => 503,
        };
    }
}
