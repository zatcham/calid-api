<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Entity\Device;
use App\Shared\Service\InfluxDBService;

class FirmwareMetricsService
{
    public function __construct(private readonly InfluxDBService $influxDBService) {}

    public function recordProgress(Device $device, string $status, int $progress): void
    {
        $point = [[
            'measurement' => 'firmware_ota',
            'tags' => [
                'device_id' => $device->getMqttClientId(),
                'status' => $status,
            ],
            'fields' => [
                'progress' => $progress,
            ],
            'time' => (new \DateTimeImmutable())->format('c'),
        ]];
        $this->influxDBService->writeData($point);
    }
}
