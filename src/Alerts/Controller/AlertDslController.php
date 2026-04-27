<?php

declare(strict_types=1);

namespace App\Alerts\Controller;

use App\Alerts\Service\AlertDslEvaluator;
use App\Shared\Response\ApiResponseTrait;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/alert/dsl', name: 'api.v1.alert.dsl.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Alert DSL', description: 'Validate alert DSL expressions')]
class AlertDslController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(private readonly AlertDslEvaluator $evaluator) {}

    #[Route('/validate', name: 'validate', methods: ['POST'])]
    public function validate(Request $request): JsonResponse
    {
        $expression = $request->toArray()['expression'] ?? null;
        if (!$expression) {
            return $this->validationErrorResponse('expression is required');
        }

        try {
            // Validate by parsing; no context evaluation needed
            $this->evaluator->evaluate($expression, ['temperature' => 0, 'humidity' => 0]);
            return $this->successResponse(['valid' => true]);
        } catch (\Throwable $e) {
            return $this->validationErrorResponse($e->getMessage());
        }
    }
}
