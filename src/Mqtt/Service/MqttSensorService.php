<?php

declare(strict_types=1);

namespace App\Mqtt\Service;

use App\Alerts\Service\SensorAlertService;
use App\Device\Repository\DeviceRepository;
use App\Device\Service\FirmwareMetricsService;
use App\Mqtt\DTO\MqttControlPayload;
use App\Mqtt\DTO\MqttFirmwareStatusPayload;
use App\Mqtt\DTO\MqttTelemetryPayload;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Service\DataNormalisationService;
use App\Shared\Service\InfluxDBService;
use App\Shared\Service\UnitConversionService;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\ConfigurationInvalidException;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;
use PhpMqtt\Client\Exceptions\DataTransferException;
use PhpMqtt\Client\Exceptions\ProtocolNotSupportedException;
use PhpMqtt\Client\Exceptions\RepositoryException;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class MqttSensorService
{
    private const QOS_LEVEL_AT_LEAST_ONCE = 1;
    private const QOS_LEVEL_EXACTLY_ONCE = 2;

    private MqttClient $client;
    private bool $isRunning = false;

    // Topic structure constants
    private const TOPIC_TELEMETRY = 'sensors/+/telemetry';
    private const TOPIC_STATUS = 'sensors/+/status';
    private const TOPIC_ACK_BASE = 'sensors/%s/ack';
    private const TOPIC_COMMAND_BASE = 'sensors/%s/commands';
    private const TOPIC_FIRMWARE_STATUS = 'devices/+/ota/status';
    private const TOPIC_DLQ = 'gateway/dlq'; // Dead Letter Queue for invalid messages

    /**
     * @throws ProtocolNotSupportedException
     */
    public function __construct(
        // Connection details from services.yaml
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
        private readonly string $clientId,
        private readonly bool $useTls,
        // Service Dependencies
        private readonly InfluxDBService $influxDBService,
        private readonly LoggerInterface $logger,
        private readonly SensorAlertService $sensorAlertService,
        private readonly ValidatorInterface $validator,
        private readonly SerializerInterface $serializer,
        private readonly DataTypeRegistryService $dataTypeRegistry,
        private readonly UnitConversionService $unitConversionService,
        private readonly SensorRepository $sensorRepository,
        private readonly DataNormalisationService $dataNormalisationService,
        private readonly DeviceRepository $deviceRepository,
        private readonly FirmwareMetricsService $firmwareMetricsService,
    ) {
        $this->client = new MqttClient($this->host, $this->port, $this->clientId);
    }

    /**
     * Establishes a persistent connection to the MQTT broker.
     */
    public function connect(): void
    {
        $connectionSettings = (new ConnectionSettings())
            ->setUsername($this->username)
            ->setPassword($this->password)
            ->setConnectTimeout(10)
            ->setUseTls($this->useTls)
            ->setKeepAliveInterval(60)
            ->setLastWillTopic(sprintf('gateways/%s/status', $this->clientId))
            ->setLastWillMessage(json_encode(['status' => 'offline', 'timestamp' => time()], JSON_THROW_ON_ERROR))
            ->setLastWillQualityOfService(self::QOS_LEVEL_AT_LEAST_ONCE);

        try {
            $this->client->connect($connectionSettings, true);
            $this->client->publish(sprintf('gateways/%s/status', $this->clientId), json_encode(['status' => 'online', 'timestamp' => time()], JSON_THROW_ON_ERROR), self::QOS_LEVEL_AT_LEAST_ONCE);
            $this->logger->info('MQTT service connected and announced online status.');
        } catch (ConfigurationInvalidException $e) {
            $this->logger->critical('MQTT configuration is invalid: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('MQTT configuration error. Please check your settings.', 0, $e);
        } catch (ConnectingToBrokerFailedException $e) {
            $this->logger->critical('Failed to connect to MQTT broker: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('Could not connect to MQTT broker. Please check your network and broker settings.', 0, $e);
        } catch (DataTransferException $e) {
            $this->logger->error('Data transfer error during MQTT connection: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('MQTT data transfer error. Please check your broker configuration.', 0, $e);
        } catch (RepositoryException $e) {
            $this->logger->error('Repository error during MQTT connection: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('MQTT repository error. Please check your broker configuration.', 0, $e);
        } catch (\Exception $e) {
            $this->logger->critical('Unexpected error during MQTT connection: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('An unexpected error occurred while connecting to the MQTT broker.', 0, $e);
        }

    }

    /**
     * Subscribes to all relevant topics and enters the main processing loop.
     */
    public function subscribe(): void
    {
        // Subscribe to telemetry data from all sensors
        try {
            $this->client->subscribe(self::TOPIC_TELEMETRY, function (string $topic, string $message) {
                $this->handleTelemetryMessage($topic, $message);
            }, self::QOS_LEVEL_AT_LEAST_ONCE);
            // Subscribe to status updates from all sensors
            $this->client->subscribe(self::TOPIC_STATUS, function (string $topic, string $message) {
                $this->handleStatusMessage($topic, $message);
            }, self::QOS_LEVEL_AT_LEAST_ONCE);
            // Subscribe to firmware OTA status updates
            $this->client->subscribe(self::TOPIC_FIRMWARE_STATUS, function (string $topic, string $message) {
                $this->handleFirmwareStatusMessage($topic, $message);
            }, self::QOS_LEVEL_AT_LEAST_ONCE);

            $this->logger->info('Subscribed to telemetry and status topics.');

            $this->isRunning = true;
            while ($this->isRunning) {
                try {
                    $this->client->loop(true);
                } catch (\Exception $e) {
                    $this->logger->error('MQTT loop interrupted. Attempting to reconnect.', ['exception' => $e]);
                    // Implement a backoff strategy before reconnecting
                    sleep(5);
                    if (!$this->client->isConnected()) {
                        $this->connect();
                    }
                }
            }
        } catch (DataTransferException $e) {
            $this->logger->error('Data transfer error during MQTT subscription: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('MQTT data transfer error. Please check your broker configuration.', 0, $e);
        } catch (RepositoryException $e) {
            $this->logger->error('Repository error during MQTT subscription: ' . $e->getMessage(), ['exception' => $e]);
            throw new \RuntimeException('MQTT repository error. Please check your broker configuration.', 0, $e);
        }
    }

    /**
     * Handles incoming sensor data. This is the most critical part of the service.
     */
    private function handleTelemetryMessage(string $topic, string $message): void
    {
        $topicParts = explode('/', $topic);
        $sensorId = $topicParts[1] ?? null;

        if (!$sensorId) {
            $this->logger->warning('Received message on invalid telemetry topic.', ['topic' => $topic]);
            return;
        }

        try {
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
                $normalised = $this->dataNormalisationService->normalizeReading($dataType, $reading);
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
            }

            // 8. Send Acknowledgement
            $this->publishAck($sensorId, $payload->messageId, true, 'Data processed successfully.');

        } catch (\Exception $e) {
            $this->logger->error('Failed to process telemetry message.', [
                'sensor_id' => $sensorId,
                'error' => $e->getMessage(),
                'message' => $message,
            ]);
            // Publish to Dead Letter Queue for manual inspection
            $this->client->publish(self::TOPIC_DLQ, $message, self::QOS_LEVEL_AT_LEAST_ONCE);

            // Acknowledge failure to the sensor
            if (isset($payload) && $payload->messageId) {
                $this->publishAck($sensorId, $payload->messageId, false, 'Processing failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Publishes an acknowledgement message back to the sensor.
     * @throws \JsonException
     */
    private function publishAck(string $sensorId, string $messageId, bool $success, string $details): void
    {
        $ackTopic = sprintf(self::TOPIC_ACK_BASE, $sensorId);
        $ackPayload = json_encode([
            'ack_for' => $messageId,
            'status' => $success ? 'success' : 'failure',
            'details' => $details,
            'timestamp' => time(),
        ], JSON_THROW_ON_ERROR);
        try {
            $this->client->publish($ackTopic, $ackPayload, self::QOS_LEVEL_AT_LEAST_ONCE);
        } catch (DataTransferException $e) {
            $this->logger->error('Failed to publish acknowledgement message.', [
                'sensor_id' => $sensorId,
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);
        } catch (RepositoryException $e) {
            $this->logger->error('Repository error while publishing acknowledgement.', [
                'sensor_id' => $sensorId,
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Unexpected error while publishing acknowledgement.', [
                'sensor_id' => $sensorId,
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Sends a control command to a specific sensor.
     * This method would be called by other services in your application.
     */
    public function sendCommand(string $sensorId, MqttControlPayload $payload): void
    {
        $commandTopic = sprintf(self::TOPIC_COMMAND_BASE, $sensorId);
        $jsonPayload = $this->serializer->serialize($payload, 'json');

        try {
            $this->client->publish($commandTopic, $jsonPayload, self::QOS_LEVEL_EXACTLY_ONCE);
            $this->logger->info('Sent command to sensor.', ['sensor_id' => $sensorId, 'command' => $payload->command]);
        } catch (DataTransferException $e) {
            $this->logger->error('Failed to send command to sensor.', [
                'sensor_id' => $sensorId,
                'command' => $payload->command,
                'error' => $e->getMessage(),
            ]);
        } catch (RepositoryException $e) {
            $this->logger->error('Repository error while sending command to sensor.', [
                'sensor_id' => $sensorId,
                'command' => $payload->command,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Processes online/offline status messages from sensors.
     * @throws \JsonException
     */
    private function handleStatusMessage(string $topic, string $message): void
    {
        $topicParts = explode('/', $topic);
        $sensorId = $topicParts[1] ?? null;
        $data = json_decode($message, true, 512, JSON_THROW_ON_ERROR);
        $status = $data['status'] ?? 'unknown';

        if ($sensorId) {
            $sensor = $this->sensorRepository->findOneBy(['uniqueId' => $sensorId]);
            if ($sensor) {
                $sensor->setStatus($status);
                $sensor->setLastSeen(new \DateTimeImmutable());
                $this->sensorRepository->save($sensor, true);
                $this->logger->info('Updated sensor status.', ['sensor_id' => $sensorId, 'status' => $status]);
            }
        }
    }

    private function handleFirmwareStatusMessage(string $topic, string $message): void
    {
        $parts = explode('/', $topic);
        $deviceId = $parts[1] ?? null;
        if (!$deviceId) {
            return;
        }
        try {
            $payload = $this->serializer->deserialize($message, MqttFirmwareStatusPayload::class, 'json');
            $device = $this->deviceRepository->findByMqttClientId($deviceId);
            if (!$device) {
                return;
            }
            $device->setOtaStatus($payload->status);
            $device->setOtaProgress($payload->progress);
            $this->deviceRepository->save($device, true);
            $this->firmwareMetricsService->recordProgress($device, $payload->status, $payload->progress ?? 0);
        } catch (\Throwable $e) {
            $this->logger->error('Failed processing firmware status', ['topic' => $topic, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Gracefully disconnects from the MQTT broker.
     */
    public function disconnect(): void
    {
        if ($this->client->isConnected()) {
            $this->isRunning = false;
            $this->client->publish(sprintf('gateways/%s/status', $this->clientId), json_encode(['status' => 'offline', 'timestamp' => time()]), self::QOS_LEVEL_AT_LEAST_ONCE);
            $this->client->disconnect();
            $this->logger->info('MQTT service disconnected.');
        }
    }
}
