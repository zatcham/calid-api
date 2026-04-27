<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\Service\TrendAnalysisService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

/**
 * API controller for sensor trend analysis.
 * All endpoints require authentication.
 */
#[Route('/api/v1/sensors/trends', name: 'api.sensors.trends.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Sensors - Trend Analysis', description: 'Trend analysis for sensors')]
class SensorTrendAnalysisController extends AbstractController
{
    public function __construct(private readonly TrendAnalysisService $trendAnalysisService)
    {
    }

    #[Route('/{dataType}', name: 'get', methods: ['GET'])]
    #[OA\Get(summary: 'Get sensor trends')]
    #[OA\Parameter(name: 'dataType', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Sensor trends')]
    #[OA\Response(response: 404, description: 'No active subscription found')]
    #[OA\Response(response: 403, description: 'Access denied')]
    public function getSensorTrends(string $dataType): JsonResponse
    {
        /** @var UserInterface $user */
        $user = $this->getUser();

        // The controller is now clean and only responsible for handling the request/response.
        $trends = $this->trendAnalysisService->getTrendsForDataTypePastMonth($user, $dataType);

        return $this->json($trends);
    }
}