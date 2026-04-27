<?php

declare(strict_types=1);

namespace App\Sensor\Service;

use App\Sensor\Entity\Sensor;
use App\Sensor\Entity\SensorCalibration;
use App\Sensor\Repository\SensorCalibrationRepository;
use App\Shared\Audit\AuditLog;
use App\Shared\Audit\AuditService;
use Doctrine\ORM\EntityManagerInterface;

class CalibrationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SensorCalibrationRepository $calibrationRepository,
        private readonly ?AuditService $auditService = null,
    ) {}

    public function createCalibration(Sensor $sensor, array $coefficients, ?string $dataType = null): SensorCalibration
    {
        $calibration = (new SensorCalibration())
            ->setSensor($sensor)
            ->setCoefficients($coefficients)
            ->setAppliedDataType($dataType);

        $this->entityManager->persist($calibration);
        $this->entityManager->flush();

        if ($this->auditService && $sensor->getUser()) {
            $this->auditService->log(
                $sensor->getUser(),
                AuditLog::EVENT_CREATED,
                $sensor,
                ['calibration' => $coefficients],
                ['data_type' => $dataType]
            );
        }

        return $calibration;
    }

    public function applyCalibration(?SensorCalibration $calibration, float $value): float
    {
        if (!$calibration) {
            return $value;
        }

        $coefficients = $calibration->getCoefficients();
        // Simple polynomial application: value = a0 + a1*x + a2*x^2 ...
        $result = 0.0;
        $power = 0;
        foreach ($coefficients as $coefficient) {
            $result += $coefficient * ($value ** $power);
            ++$power;
        }

        return $result;
    }

    /**
     * Get the most recent calibration for a sensor and optional data type.
     */
    public function getLatestCalibration(Sensor $sensor, ?string $dataType = null): ?SensorCalibration
    {
        $qb = $this->calibrationRepository->createQueryBuilder('c')
            ->andWhere('c.sensor = :sensor')
            ->setParameter('sensor', $sensor)
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults(1);

        if ($dataType) {
            $qb->andWhere('c.appliedDataType = :dataType')
                ->setParameter('dataType', $dataType);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }
}
