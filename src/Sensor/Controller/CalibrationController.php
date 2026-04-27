<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\Repository\SensorCalibrationRepository;
use App\Sensor\Repository\SensorRepository;
use App\Sensor\Service\CalibrationService;
use App\Shared\Response\ApiResponseTrait;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sensors', name: 'api.v1.sensors.calibration.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Sensor - Calibration', description: 'Manage sensor calibration curves')]
class CalibrationController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SensorRepository $sensorRepository,
        private readonly SensorCalibrationRepository $calibrationRepository,
        private readonly CalibrationService $calibrationService,
    ) {}

    #[Route('/{id}/calibration', name: 'set_calibration', methods: ['POST'])]
    public function setCalibration(int $id, Request $request): JsonResponse
    {
        $sensor = $this->sensorRepository->find($id);
        if (!$sensor || ($sensor->getUser() !== $this->getUser() && !$this->isGranted('ROLE_ADMIN'))) {
            return $this->notFoundResponse('Sensor not found');
        }

        $payload = $request->toArray();
        $coefficients = $payload['coefficients'] ?? null;
        $dataType = $payload['data_type'] ?? null;

        if (!is_array($coefficients) || count($coefficients) === 0) {
            return $this->validationErrorResponse('coefficients array is required');
        }
        if (array_filter($coefficients, static fn($c) => !is_numeric($c))) {
            return $this->validationErrorResponse('coefficients must be numeric');
        }

        $calibration = $this->calibrationService->createCalibration($sensor, $coefficients, $dataType);

        return $this->successResponse([
            'id' => $calibration->getId(),
            'coefficients' => $calibration->getCoefficients(),
            'data_type' => $calibration->getAppliedDataType(),
            'created_at' => $calibration->getCreatedAt()->format('c'),
        ]);
    }

    #[Route('/{id}/calibration/history', name: 'calibration_history', methods: ['GET'])]
    public function history(int $id): JsonResponse
    {
        $sensor = $this->sensorRepository->find($id);
        if (!$sensor || ($sensor->getUser() !== $this->getUser() && !$this->isGranted('ROLE_ADMIN'))) {
            return $this->notFoundResponse('Sensor not found');
        }

        $history = $this->calibrationRepository->findLatestBySensor($sensor, 20);

        return $this->successResponse([
            'history' => array_map(fn($c) => [
                'id' => $c->getId(),
                'coefficients' => $c->getCoefficients(),
                'data_type' => $c->getAppliedDataType(),
                'created_at' => $c->getCreatedAt()->format('c'),
            ], $history),
        ]);
    }
}
