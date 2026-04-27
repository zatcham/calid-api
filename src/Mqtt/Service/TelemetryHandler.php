<?php

declare(strict_types=1);

namespace App\Mqtt\Service;

use App\Alerts\Service\SensorAlertService;
use App\Mqtt\DTO\MqttTelemetryPayload;
use App\Shared\Realtime\RealtimeHubInterface;
use App\Shared\Realtime\RealtimeMessage;
use App\Shared\Service\DataNormalisationService;
use App\Shared\Service\InfluxDBService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class TelemetryHandler
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly DataNormalisationService $dataNormalisationService,
        private readonly SensorAlertService $sensorAlertService,
        private readonly InfluxDBService $influxDBService,
        private readonly LoggerInterface $logger,
        private readonly RealtimeHubInterface $realtimeHub,
    ) {
    }

    /**
     * Processes a telemetry message.
     * 
     * @param string $topic
     * @param string $message
     * @return string|null The message ID if available, for ACK purposes.
     * @throws \Exception If processing fails.
     */
    public function handle(string $topic, string $message): ?string
    {
        $topicParts = explode('/', $topic);
        $sensorId = $topicParts[1] ?? null;

        if (!$sensorId) {
            $this->logger->warning('Received message on invalid telemetry topic.', ['topic' => $topic]);
            return null;
        }

        /** @var MqttTelemetryPayload $payload */
        $payload = $this->serializer->deserialize($message, MqttTelemetryPayload::class, 'json');

        // 1. Data Integrity Check
        $expectedChecksum = hash('sha256', json_encode($payload->data));
        if ($payload->checksum !== $expectedChecksum) {
            throw new \Exception('Payload checksum mismatch. Data may be corrupted.');
        }

        // 2. Validation
        $violations = $this->validator->validate($payload);
        if (count($violations) > 0) {
            throw new \Exception('Payload validation failed: ' . (string) $violations);
        }

        $pointData = [];
        foreach ($payload->data as $dataType => $reading) {
            $normalised = $this->dataNormalisationService->normaliseReading($dataType, $reading);
            if ($normalised === null) {
                continue;
            }

            $canonicalValue = $normalised['value'];
            $canonicalUnit = $normalised['unit'];

            $this->sensorAlertService->checkAndTriggerAlert($sensorId, $dataType, $canonicalValue);

            $pointData[] = [
                'measurement' => 'sensor_telemetry',
                'tags' => [
                    'sensor_id' => $sensorId,
                    'data_type' => $dataType,
                    'unit' => $canonicalUnit,
                ],
                'fields' => [
                    'value' => $canonicalValue,
                ],
                'time' => (new \DateTimeImmutable($payload->timestamp))->format('c'),
            ];
        }

        // 7. Write to Database
        if (!empty($pointData)) {
            $this->influxDBService->writeData($pointData);
            $this->logger->info('Successfully processed and stored telemetry data.', ['sensor_id' => $sensorId, 'points' => count($pointData)]);

            // 8. Publish to realtime hub for live updates
            $this->publishRealtimeUpdate($sensorId, $pointData, $payload->timestamp);
        }

        return $payload->messageId;
    }

    /**
     * Publish telemetry data to the realtime hub for live updates.
     */
    private function publishRealtimeUpdate(string $sensorId, array $pointData, string $timestamp): void
    {
        try {
            $readings = [];
            foreach ($pointData as $point) {
                $readings[$point['tags']['data_type']] = [
                    'value' => $point['fields']['value'],
                    'unit' => $point['tags']['unit'],
                ];
            }

            $message = new RealtimeMessage(
                event: 'telemetry',
                data: [
                    'sensor_id' => $sensorId,
                    'readings' => $readings,
                    'timestamp' => $timestamp,
                ]
            );

            $this->realtimeHub->publish("sensor.{$sensorId}", $message);
        } catch (\Exception $e) {
            // Don't let realtime failures affect telemetry processing
            $this->logger->warning('Failed to publish realtime update', [
                'sensor_id' => $sensorId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
