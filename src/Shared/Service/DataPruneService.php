<?php
// src/Service/PruneService.php

namespace App\Shared\Service;

use App\Sensor\Entity\Sensor;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class DataPruneService
{
    private InfluxDBService $influxDBService;
    private EntityManagerInterface $entityManager;

    public function __construct(InfluxDBService $influxDBService, EntityManagerInterface $entityManager)
    {
        $this->influxDBService = $influxDBService;
        $this->entityManager = $entityManager;
    }

    public function pruneData(?string $dataType = null): void
    {
        $users = $this->entityManager->getRepository(User::class)->findAll();

        foreach ($users as $user) {
            $plan = $user->getPlan();
            if (!$plan) { // Set a default plan if none is assigned otherwise null error
                $plan = 'free';
            }
            $retentionPeriod = $this->getRetentionPeriod($plan);
            $deleteBefore = (new \DateTime())->sub(new \DateInterval($retentionPeriod))->format('Y-m-d\TH:i:s\Z');

            // Fetch the user's sensors
            $sensors = $this->entityManager->getRepository(Sensor::class)->findBy(['user' => $user]);

            foreach ($sensors as $sensor) {
                $sensorId = $sensor->getUniqueId();
                $filterDataType = $dataType ? sprintf(' and r.data_type == "%s"', $dataType) : '';
                $fluxQuery = sprintf(
                    'from(bucket: "%s")
                     |> range(start: 0)
                     |> filter(fn: (r) => r._time < time(v: "%s") and r.sensor_id == "%s"%s)
                     |> drop(columns: ["_value"])',
                    $_ENV['INFLUXDB_BUCKET'],
                    $deleteBefore,
                    $sensorId,
                    $filterDataType
                );

                $this->influxDBService->queryData($fluxQuery);
            }
        }
    }

    private function getRetentionPeriod(string $plan): string
    {
        switch ($plan) {
            case 'free':
                return 'P7D'; // 7 days
            case 'basic':
                return 'P30D'; // 30 days
            case 'premium':
                return 'P365D'; // 365 days
            default:
                return 'P100D'; // default to 7 days for unknown plans
        }
    }
}
