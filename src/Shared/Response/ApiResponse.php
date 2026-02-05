<?php

declare(strict_types=1);

namespace App\Shared\Response;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Uid\Uuid;

class ApiResponse
{
    private bool $success;
    private mixed $data;
    private ?array $error;
    private array $meta;

    public function __construct(
        bool $success,
        mixed $data = null,
        ?ApiErrorCode $errorCode = null,
        ?string $errorMessage = null,
        ?string $requestId = null,
        array $meta = [],
    ) {
        $this->success = $success;
        $this->data = $data;
        $this->error = $errorCode ? [
            'code' => $errorCode->value,
            'message' => $errorMessage ?? $errorCode->getDefaultMessage(),
        ] : null;
        $this->meta = array_merge([
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'request_id' => $requestId ?? Uuid::v4()->toRfc4122(),
        ], $meta);
    }

    public static function success(mixed $data = null, ?string $requestId = null, array $meta = []): self
    {
        return new self(
            success: true,
            data: $data,
            requestId: $requestId,
            meta: $meta,
        );
    }

    public static function error(
        ApiErrorCode $code,
        ?string $message = null,
        mixed $data = null,
        ?string $requestId = null,
        array $meta = [],
    ): self {
        return new self(
            success: false,
            data: $data,
            errorCode: $code,
            errorMessage: $message,
            requestId: $requestId,
            meta: $meta,
        );
    }

    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'data' => $this->data,
            'error' => $this->error,
            'meta' => $this->meta,
        ];
    }

    public function toJsonResponse(int $status = 200): JsonResponse
    {
        return new JsonResponse($this->toArray(), $status);
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function getData(): mixed
    {
        return $this->data;
    }

    public function getError(): ?array
    {
        return $this->error;
    }

    public function getMeta(): array
    {
        return $this->meta;
    }
}
