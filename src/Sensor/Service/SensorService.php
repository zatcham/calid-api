<?php

declare(strict_types=1);

namespace App\Sensor\Service;

use App\Sensor\Entity\Sensor;
use App\Shared\Service\InfluxDBService;

class SensorService
{
    private InfluxDBService $influxDBService;

    public function __construct(InfluxDBService $influxDBService)
    {
        $this->influxDBService = $influxDBService;
    }

    public function sensorToArray(Sensor $sensor): array
    {
        $tagsArray = [];
        foreach ($sensor->getTags() as $tag) {
            $tagsArray[] = [
                'name' => $tag->getName(),
                'unique_id' => $tag->getUniqueId(),
                'created_at' => $tag->getCreatedAt()->format('Y-m-d H:i:s'),
            ];
        }

        return [
            'id' => $sensor->getId(),
            'name' => $sensor->getName(),
            'location' => $sensor->getLocation(),
            'status' => $sensor->getStatus(),
            'unique_id' => $sensor->getUniqueId(),
            'data_types' => $sensor->getDataTypes(),
            'last_seen' => $this->influxDBService->getLastSeenFromInflux($sensor->getUniqueId()),
            'tags' => $tagsArray,
        ];
    }
}
