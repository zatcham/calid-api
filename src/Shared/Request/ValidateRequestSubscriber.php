<?php

declare(strict_types=1);

namespace App\Shared\Request;

use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponse;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ValidateRequestSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', 50],
        ];
    }

    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        $attr = $this->getAttribute($request);
        if (!$attr) {
            return;
        }

        $dto = $this->deserialize($request, $attr->dtoClass);
        $violations = $this->validator->validate($dto);
        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[$violation->getPropertyPath()][] = $violation->getMessage();
            }

            $response = ApiResponse::error(
                ApiErrorCode::VALIDATION_ERROR,
                'Validation failed',
                ['errors' => $errors],
            )->toJsonResponse(ApiErrorCode::VALIDATION_ERROR->getDefaultHttpStatus());

            $event->setController(fn () => $response);
            return;
        }

        $args = $event->getArguments();
        array_unshift($args, $dto);
        $event->setArguments($args);
    }

    private function deserialize(Request $request, string $dtoClass): object
    {
        $content = $request->getContent();
        if (!$content) {
            throw new BadRequestHttpException('Empty request body');
        }

        try {
            return $this->serializer->deserialize($content, $dtoClass, 'json');
        } catch (\Throwable) {
            throw new BadRequestHttpException('Invalid JSON body');
        }
    }

    private function getAttribute(Request $request): ?ValidateRequest
    {
        $controller = $request->attributes->get('_controller');
        if (!is_array($controller) || !isset($controller[0], $controller[1])) {
            return null;
        }

        [$object, $method] = $controller;
        $reflection = new \ReflectionMethod($object, $method);
        $attrs = $reflection->getAttributes(ValidateRequest::class);
        return $attrs ? $attrs[0]->newInstance() : null;
    }
}
