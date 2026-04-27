<?php

declare(strict_types=1);

namespace App\Sensor\Resolver;

use App\Sensor\DTO\SensorDataQuery;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class SensorDataQueryResolver implements ValueResolverInterface
{
    public function __construct(private readonly ValidatorInterface $validator) {}

    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== SensorDataQuery::class) {
            return [];
        }

        $queryDto = new SensorDataQuery($request);

        $violations = $this->validator->validate($queryDto);
        if (count($violations) > 0) {
            throw new BadRequestHttpException((string) $violations);
        }

        return [$queryDto];
    }
}