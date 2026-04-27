<?php

declare(strict_types=1);
// src/Service/PruneService.php

namespace App\Shared\Service;

use App\Sensor\Entity\Sensor;
use App\Shared\Repository\RetentionPolicyRepository;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class DataPruneService
{
    private InfluxDBService $influxDBService;
    private EntityManagerInterface $entityManager;
    private RetentionPolicyRepository $retentionPolicyRepository;

    public function __construct(InfluxDBService $influxDBService, EntityManagerInterface $entityManager, RetentionPolicyRepository $retentionPolicyRepository)
    {
        $this->influxDBService = $influxDBService;
        $this->entityManager = $entityManager;
        $this->retentionPolicyRepository = $retentionPolicyRepository;
    }

    public function pruneData(?string $dataType = null): void
    {
        $policies = $dataType
            ? array_filter([$this->retentionPolicyRepository->findByDataType($dataType)])
            : $this->retentionPolicyRepository->findAll();

        foreach ($policies as $policy) {
            $deleteBefore = (new \DateTimeImmutable())->sub(new \DateInterval(sprintf('P%dD', $policy->getRetentionDays())));
            $predicate = sprintf('_measurement="sensor_telemetry" AND data_type="%s"', $policy->getDataType());
            $this->influxDBService->deleteRange(new \DateTimeImmutable('-100 years'), $deleteBefore, $predicate);
        }
    }

    public function deleteUserData(User $user, ?string $dataType = null): void
    {
        $sensors = $this->entityManager->getRepository(Sensor::class)->findBy(['user' => $user]);
        if (empty($sensors)) {
            return;
        }

        $predicateParts = [];
        foreach ($sensors as $sensor) {
            $sensorId = $sensor->getUniqueId();
            if ($sensorId === null) {
                continue;
            }
            $predicateParts[] = sprintf('(sensor_id="%s"%s)', $sensorId, $dataType ? sprintf(' AND data_type="%s"', $dataType) : '');
        }

        if (empty($predicateParts)) {
            return;
        }

        $predicate = sprintf('_measurement="sensor_telemetry" AND (%s)', implode(' OR ', $predicateParts));
        $this->influxDBService->deleteRange(new \DateTimeImmutable('-100 years'), new \DateTimeImmutable('+1 day'), $predicate);
    }
}
