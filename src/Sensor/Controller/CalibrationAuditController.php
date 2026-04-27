<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorCalibrationRepository;
use App\Shared\Audit\AuditService;
use App\Shared\Response\ApiResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use OpenApi\Attributes as OA;

#[Route('/api/v1/sensors', name: 'api.v1.sensors.calibration.audit.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Sensor Calibration', description: 'Calibration audit history')]
class CalibrationAuditController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly AuditService $auditService,
        private readonly SensorCalibrationRepository $calibrationRepository,
    ) {}

    #[Route('/{id}/calibration/audit', name: 'calibration_audit', methods: ['GET'])]
    public function audit(Sensor $sensor): JsonResponse
    {
        $user = $this->getUser();
        if ($sensor->getUser() !== $user && !$this->isGranted('ROLE_ADMIN')) {
            return $this->notFoundResponse('Sensor not found');
        }

        $history = $this->calibrationRepository->findLatestBySensor($sensor, 50);
        $auditLogs = $this->auditService->history(Sensor::class, (string) $sensor->getId(), 50);

        return $this->successResponse([
            'calibration_history' => array_map(fn($c) => [
                'id' => $c->getId(),
                'coefficients' => $c->getCoefficients(),
                'data_type' => $c->getAppliedDataType(),
                'created_at' => $c->getCreatedAt()->format('c'),
            ], $history),
            'audit' => array_map(fn($log) => [
                'event' => $log->getEvent(),
                'created_at' => $log->getCreatedAt()->format('c'),
                'user' => $log->getUser()?->getId(),
            ], $auditLogs),
        ]);
    }
}
