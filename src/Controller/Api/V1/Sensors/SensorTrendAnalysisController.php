<?php

namespace App\Controller\Api\V1\Sensors;

use App\Entity\Sensor;
use App\Service\TrendAnalysisService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SensorTrendAnalysisController extends AbstractController
{

    private TrendAnalysisService $trendAnalysisService;

    public function __construct(TrendAnalysisService $trendAnalysisService)
    {
        $this->trendAnalysisService = $trendAnalysisService;
    }

    public function getTemperatureTrendsPastMonth(Sensor $sensor): array
    {
        $trends = $this->trendAnalysisService->getTemperatureTrendsPastMonth($sensor);

        return $this->json($trends);
    }

    #[Route('/api/v1/sensors/trends/temperature', name: 'api.sensors.trends_temperature', methods: ['GET'])]
    public function getTemperatureTrends(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Unauthorized'], 401);
        }

        $trends = $this->trendAnalysisService->getTemperatureTrendsPastMonth($user);

        return new JsonResponse($trends, Response::HTTP_OK);
    }

}