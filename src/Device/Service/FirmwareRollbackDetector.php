<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Entity\Device;
use App\Device\Repository\DeviceRepository;
use App\Shared\Service\InfluxDBService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class FirmwareRollbackDetector
{
    public function __construct(
        private readonly DeviceRepository $deviceRepository,
        private readonly InfluxDBService $influxDBService,
        private readonly FirmwareService $firmwareService,
        private readonly DeviceCommandService $commandService,
        #[Autowire('%env(INFLUXDB_BUCKET)%')] private readonly string $influxDbBucket,
        private readonly ?\PhpMqtt\Client\MqttClient $mqttClient = null,
    ) {}

    public function detectAndRollback(string $version, float $failureRateThreshold = 0.2): int
    {
        $devices = $this->deviceRepository->findBy(['targetFirmwareVersion' => $version]);
        if (empty($devices)) {
            return 0;
        }

        $failures = 0;
        foreach ($devices as $device) {
            if ($this->hasRecentFailure($device)) {
                ++$failures;
            }
        }

        $rate = $failures / max(1, count($devices));
        if ($rate >= $failureRateThreshold) {
            $stable = $this->firmwareService->getStableRelease();
            if (!$stable) {
                return 0;
            }
            foreach ($devices as $device) {
                $this->firmwareService->rollbackToStable($device);
                $payload = $this->commandService->generateFirmwareUpdateCommand(
                    $this->firmwareService->resolveDownloadUrl($stable),
                    $stable->getVersion()
                );
                $this->mqttClient?->publish(
                    sprintf('devices/%s/commands', $device->getMqttClientId()),
                    json_encode($payload, JSON_THROW_ON_ERROR)
                );
            }
            return count($devices);
        }

        return 0;
    }

    private function hasRecentFailure(Device $device): bool
    {
        $bucket = $this->influxDbBucket;
        $query = sprintf(
            'from(bucket: "%s") |> range(start: -1h) |> filter(fn: (r) => r._measurement == "firmware_ota" and r.device_id == "%s" and r.status == "failed") |> last()',
            $bucket,
            $device->getMqttClientId()
        );
        $result = $this->influxDBService->queryData($query);
        $records = array_merge(...array_map(fn($t) => $t->records, $result ?: []));
        return !empty($records);
    }
}
