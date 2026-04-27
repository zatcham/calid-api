<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Shared\Exception\NoDataException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use App\Shared\Response\ApiResponse;
use App\Shared\Response\ApiErrorCode;

class ExceptionListener
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $appEnv,
    ) {
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $response = new JsonResponse();

        switch (true) {
            case $exception instanceof NoDataException:
                $response = ApiResponse::error(ApiErrorCode::NOT_FOUND, $exception->getMessage())->toJsonResponse(Response::HTTP_NOT_FOUND);
                break;

            case $exception instanceof HttpExceptionInterface:
                $response = ApiResponse::error(
                    ApiErrorCode::BAD_REQUEST,
                    $exception->getMessage()
                )->toJsonResponse($exception->getStatusCode());
                $response->headers->replace($exception->getHeaders());
                break;

            default:
                $this->logger->error(
                    sprintf('An unhandled exception occurred: %s', $exception->getMessage()),
                    ['exception' => $exception]
                );
                $response = ApiResponse::error(ApiErrorCode::INTERNAL_ERROR, 'An internal server error occurred.')->toJsonResponse(Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $event->setResponse($response);
    }

    /**
     * Builds error response data, including debug info only in non-production environments.
     */
    private function buildErrorResponse(string $message, \Throwable $exception): array
    {
        $data = ['message' => $message];

        if ($this->appEnv !== 'prod') {
            $data['debug'] = $exception->getMessage();
            $data['trace'] = $exception->getTraceAsString();
        }

        return $data;
    }
}
