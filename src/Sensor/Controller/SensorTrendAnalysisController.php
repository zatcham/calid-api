<?php

namespace App\Sensor\Controller;

use App\Sensor\Service\TrendAnalysisService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

#[Route('/api/v1/sensors/trends', name: 'api.sensors.trends.')]
class SensorTrendAnalysisController extends AbstractController
{
    public function __construct(private readonly TrendAnalysisService $trendAnalysisService)
    {
    }

    #[Route('/{dataType}', name: 'api.sensors.trends', methods: ['GET'])]
    public function getSensorTrends(string $dataType): JsonResponse
    {
        /** @var UserInterface $user */
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Unauthorized'], 401);
        }

        // The controller is now clean and only responsible for handling the request/response.
        $trends = $this->trendAnalysisService->getTrendsForDataTypePastMonth($user, $dataType);

        return $this->json($trends);
    }
}