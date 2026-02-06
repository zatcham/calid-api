<?php

declare(strict_types=1);

namespace App\Shared\Response;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Automatically wraps controller results into ApiResponse.
 * - If controller returns ApiResponse, pass through.
 * - If controller returns JsonResponse, leave it as-is.
 * - If controller returns scalar/array/object, wrap in ApiResponse::success.
 * - Exceptions handled by ExceptionListener; this only standardizes successful responses.
 */
class ApiResponseWrapperListener implements EventSubscriberInterface
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::VIEW => ['onKernelView', 0],
        ];
    }

    public function onKernelView(ViewEvent $event): void
    {
        $controllerResult = $event->getControllerResult();

        // Respect existing responses (e.g., streams/binary)
        if ($controllerResult instanceof JsonResponse || $controllerResult instanceof \Symfony\Component\HttpFoundation\Response) {
            return;
        }

        // Allow controllers to return ApiResponse directly
        if ($controllerResult instanceof ApiResponse) {
            $event->setResponse($controllerResult->toJsonResponse());
            return;
        }

        // Do not wrap sub-requests (e.g., fragments)
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $this->requestStack->getCurrentRequest();
        $requestId = $request?->attributes->get('request_id');

        $event->setResponse(ApiResponse::success($controllerResult, $requestId)->toJsonResponse());
    }
}
