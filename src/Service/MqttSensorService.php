<?php

namespace App\Service;

use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;

class MqttSensorService
{
    private MqttClient $client;
    private bool $isRunning = false;

    public function __construct(private readonly string $host,
    private readonly int $port, private readonly string $username,
    private readonly string $password, private readonly string $clientId,
    private readonly InfluxDBService $influxDBService,
    private readonly LoggerInterface $logger,
    private readonly SensorAlertService $sensorAlertService)
    {
        $this->client = new MqttClient($this->host, $this->port, $this->clientId);
    }

    public function connect() : void
    {
        try {
            $connectionSettings = (new ConnectionSettings())
                ->setUsername($this->username)
                ->setPassword($this->password)
                ->setConnectTimeout(5)
                ->setUseTls(true)
                ->setKeepAliveInterval(60)
                ->setLastWillTopic('sensor/status')
                ->setLastWillMessage('offline')
                ->setLastWillQualityOfService(1);

            $this->client->connect($connectionSettings);
            $this->logger->info('Connected to MQTT broker');
            $this->isRunning = true;
        } catch (\Exception $e) {
            $this->logger->error('Failed to connect to MQTT broker: ' . $e->getMessage());
            throw $e;
        }
    }

    public function subscribe() : void
    {
        try {
            $this->client->subscribe('sensors/+/data', function ($topic, $message) {
                $this->handleMessage($topic, $message);
            });
            $this->isRunning = true;
            while ($this->isRunning) {
                $this->client->loop(true);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to subscribe to MQTT topics: ' . $e->getMessage());
            throw $e;
        }
    }

    private function handleMessage(string $topic, string $message) : void
    {
        try {
            $data = json_decode($message, true);

            if (!$data || !is_array($data)) {
                $this->logger->error('Received invalid JSON on topic ' . $topic);
                return;
            }

            // Extract sensor ID from tpoic (format: sensors/{sensorId}/data)
            $topicParts = explode('/', $topic);
            $sensorId = $topicParts[1] ?? null;

            if (!$sensorId) {
                $this->logger->error('Received invalid topic ' . $topic);
                return;
            }

            $pointData = [];

            // Handle multiple entries and arrays of entries
            $entries = isset($data[0]) ? $data : [$data];

            foreach ($entries as $entry) {
                if (!$this->validateEntry($entry)) {
                    $this->logger->warning('Received invalid entry format ', ['entry' => $entry]);
                    continue;
                }

                $value = (float) $entry['value'];

                // Check for alerts
                $this->sensorAlertService->checkAndTriggerAlert($sensorId, $entry['data_type'], $value);

                $pointData[] = [
                    'measurement' => 'sensor_data',
                    'tags' => [
                        'sensor_id' => $sensorId,
                        'type' => $entry['type'] ?? 'unknown'
                    ],
                    'fields' => [
                        'value' => $entry['value'] ?? 0
                    ],
                    'timestamp' => $entry['timestamp'] ?? time()
                ];
            }
            if (!empty($pointData)) {
                $this->influxDBService->writeData($pointData);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed processing MQTT Message: ' . $e->getMessage(), [
                'topic' => $topic,
                'message' => $message
            ]);
        }
    }

    private function validateEntry(array $entry): bool
    {
        return isset($entry['time'], $entry['data_type'], $entry['value'], $entry['unit']);
    }

    public function disconnect(): void
    {
        if ($this->client->isConnected()) {
            $this->isRunning = false;
            $this->client->publish('sensor/status', 'offline', 1);
            $this->client->disconnect();
        }
    }


}