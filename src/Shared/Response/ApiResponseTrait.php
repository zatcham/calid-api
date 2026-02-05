<?php

declare(strict_types=1);

namespace App\Shared\Response;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

trait ApiResponseTrait
{
    protected function successResponse(mixed $data = null, int $status = Response::HTTP_OK, array $meta = []): JsonResponse
    {
        return ApiResponse::success($data, meta: $meta)->toJsonResponse($status);
    }

    protected function errorResponse(
        ApiErrorCode $code,
        ?string $message = null,
        int $status = Response::HTTP_BAD_REQUEST,
    ): JsonResponse {
        return ApiResponse::error($code, $message)->toJsonResponse($status);
    }

    protected function notFoundResponse(?string $message = null): JsonResponse
    {
        return ApiResponse::error(
            ApiErrorCode::NOT_FOUND,
            $message,
        )->toJsonResponse(Response::HTTP_NOT_FOUND);
    }

    protected function unauthorizedResponse(?string $message = null): JsonResponse
    {
        return ApiResponse::error(
            ApiErrorCode::UNAUTHORIZED,
            $message,
        )->toJsonResponse(Response::HTTP_UNAUTHORIZED);
    }

    protected function forbiddenResponse(?string $message = null): JsonResponse
    {
        return ApiResponse::error(
            ApiErrorCode::FORBIDDEN,
            $message,
        )->toJsonResponse(Response::HTTP_FORBIDDEN);
    }

    protected function validationErrorResponse(array|string $errors): JsonResponse
    {
        $message = is_array($errors) ? implode(', ', $errors) : $errors;

        return ApiResponse::error(
            ApiErrorCode::VALIDATION_ERROR,
            $message,
            is_array($errors) ? ['errors' => $errors] : null,
        )->toJsonResponse(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    protected function internalErrorResponse(?string $message = null): JsonResponse
    {
        return ApiResponse::error(
            ApiErrorCode::INTERNAL_ERROR,
            $message ?? 'An unexpected error occurred',
        )->toJsonResponse(Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    protected function createdResponse(mixed $data = null, array $meta = []): JsonResponse
    {
        return ApiResponse::success($data, meta: $meta)->toJsonResponse(Response::HTTP_CREATED);
    }

    protected function noContentResponse(): JsonResponse
    {
        return ApiResponse::success()->toJsonResponse(Response::HTTP_NO_CONTENT);
    }
}
