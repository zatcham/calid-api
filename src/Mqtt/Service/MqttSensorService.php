<?php

namespace App\Mqtt\Service;

use App\Alerts\Service\SensorAlertService;
use App\Shared\Service\InfluxDBService;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class MqttSensorService
{
    private MqttClient $client;
    private bool $isRunning = false;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
        private readonly string $clientId,
        private readonly bool $tlsStatus,
        private readonly InfluxDBService $influxDBService,
        private readonly LoggerInterface $logger,
        private readonly SensorAlertService $sensorAlertService,
        private readonly ValidatorInterface $validator
    ) {
        $this->client = new MqttClient($this->host, $this->port, $this->clientId);
    }

    public function connect(): void
    {
        try {
            $connectionSettings = (new ConnectionSettings())
                ->setUsername($this->username)
                ->setPassword($this->password)
                ->setConnectTimeout(5)
                ->setUseTls($this->tlsStatus) // Assuming you are using TLS
                ->setKeepAliveInterval(60)
                ->setLastWillTopic('sensor/status')
                ->setLastWillMessage(json_encode(['id' => $this->clientId, 'status' => 'offline']))
                ->setLastWillQualityOfService(1);

            $this->client->connect($connectionSettings);
            $this->client->publish('sensor/status', json_encode(['id' => $this->clientId, 'status' => 'online']), 1);
            $this->logger->info('Connected to MQTT broker');
        } catch (\Exception $e) {
            $this->logger->error('Failed to connect to MQTT broker: ' . $e->getMessage());
            throw $e;
        }
    }

    public function subscribe(): void
    {
        try {
            // Subscribe to a wildcard topic for all sensors
            $this->client->subscribe('sensors/+/data', function ($topic, $message) {
                $this->handleMessage($topic, $message);
            }, 1);

            $this->isRunning = true;
            while ($this->isRunning) {
                $this->client->loop(true);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to subscribe to MQTT topics: ' . $e->getMessage());
            throw $e;
        }
    }

    private function handleMessage(string $topic, string $message): void
    {
        try {
            $data = json_decode($message, true, 512, JSON_THROW_ON_ERROR);
            $entries = isset($data[0]) ? $data : [$data];

            $topicParts = explode('/', $topic);
            $sensorId = $topicParts[1] ?? null;

            if (!$sensorId) {
                $this->logger->error('Invalid topic format, could not extract sensor ID.', ['topic' => $topic]);
                return;
            }

            $pointData = [];

            foreach ($entries as $entry) {
                // Add sensor_id to the entry for validation
                $entry['sensor_id'] = $sensorId;

                $violations = $this->validator->validate($entry, $this->getValidationConstraints());

                if (count($violations) > 0) {
                    $this->logger->warning('Received invalid data format.', [
                        'entry' => $entry,
                        'errors' => (string) $violations
                    ]);
                    continue;
                }

                $value = (float) $entry['value'];
                $this->sensorAlertService->checkAndTriggerAlert($sensorId, $entry['data_type'], $value);

                $pointData[] = [
                    'measurement' => 'sensorData',
                    'tags' => [
                        'sensor_id' => $sensorId,
                        'data_type' => $entry['data_type'],
                        'unit' => $entry['unit'],
                    ],
                    'fields' => [
                        'value' => $value,
                    ],
                    'time' => $entry['time']
                ];
            }

            if (!empty($pointData)) {
                $this->influxDBService->writeData($pointData);
            }
        } catch (\JsonException $e) {
            $this->logger->error('Invalid JSON received on topic.', ['topic' => $topic, 'error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $this->logger->error('Failed to process MQTT message.', [
                'topic' => $topic,
                'message' => $message,
                'error' => $e->getMessage()
            ]);
        }
    }

    private function getValidationConstraints(): Assert\Collection
    {
        // Reusing the same validation constraints as the HTTP endpoint
        return new Assert\Collection([
            'fields' => [
                'time' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
                'sensor_id' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
                'data_type' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
                'value' => new Assert\Required([new Assert\Type('numeric'), new Assert\NotBlank()]),
                'unit' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank()]),
            ],
            'allowExtraFields' => true, // Be more lenient with extra fields from sensors
        ]);
    }

    public function disconnect(): void
    {
        if ($this->client->isConnected()) {
            $this->isRunning = false;
            $this->client->publish('sensor/status', json_encode(['id' => $this->clientId, 'status' => 'offline']), 1);
            $this->client->disconnect();
        }
    }
}