<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mqtt;

use App\Alerts\Service\SensorAlertService;
use App\Device\Entity\Device;
use App\Device\Repository\DeviceRepository;
use App\Device\Service\FirmwareMetricsService;
use App\Mqtt\DTO\MqttTelemetryPayload;
use App\Mqtt\Service\DataTypeRegistryService;
use App\Mqtt\Service\MqttSensorService;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Service\DataNormalisationService;
use App\Shared\Service\InfluxDBService;
use App\Shared\Service\UnitConversionService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class MqttSensorServiceTest extends TestCase
{
    private MockObject&InfluxDBService $influxDBService;
    private MockObject&LoggerInterface $logger;
    private MockObject&SensorAlertService $sensorAlertService;
    private MockObject&ValidatorInterface $validator;
    private MockObject&SerializerInterface $serializer;
    private MockObject&DataTypeRegistryService $dataTypeRegistry;
    private MockObject&UnitConversionService $unitConversionService;
    private MockObject&SensorRepository $sensorRepository;
    private MockObject&DataNormalisationService $dataNormalisationService;
    private MockObject&DeviceRepository $deviceRepository;
    private MockObject&FirmwareMetricsService $firmwareMetricsService;

    protected function setUp(): void
    {
        $this->influxDBService = $this->createMock(InfluxDBService::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->sensorAlertService = $this->createMock(SensorAlertService::class);
        $this->validator = $this->createMock(ValidatorInterface::class);
        $this->serializer = $this->createMock(SerializerInterface::class);
        $this->dataTypeRegistry = $this->createMock(DataTypeRegistryService::class);
        $this->unitConversionService = $this->createMock(UnitConversionService::class);
        $this->sensorRepository = $this->createMock(SensorRepository::class);
        $this->dataNormalisationService = $this->createMock(DataNormalisationService::class);
        $this->deviceRepository = $this->createMock(DeviceRepository::class);
        $this->firmwareMetricsService = $this->createMock(FirmwareMetricsService::class);
    }

    /**
     * Creates a partially mocked MqttSensorService for testing private methods.
     * Uses reflection to call private handleTelemetryMessage method.
     */
    private function createService(): MqttSensorService
    {
        return new MqttSensorService(
            host: 'localhost',
            port: 1883,
            username: 'test',
            password: 'test',
            clientId: 'test-client',
            useTls: false,
            influxDBService: $this->influxDBService,
            logger: $this->logger,
            sensorAlertService: $this->sensorAlertService,
            validator: $this->validator,
            serializer: $this->serializer,
            dataTypeRegistry: $this->dataTypeRegistry,
            unitConversionService: $this->unitConversionService,
            sensorRepository: $this->sensorRepository,
            dataNormalisationService: $this->dataNormalisationService,
            deviceRepository: $this->deviceRepository,
            firmwareMetricsService: $this->firmwareMetricsService,
        );
    }

    /**
     * Invokes a private method on the service for testing purposes.
     */
    private function invokePrivateMethod(object $object, string $methodName, array $parameters): mixed
    {
        $reflection = new \ReflectionClass($object);
        $method = $reflection->getMethod($methodName);
        $method->setAccessible(true);

        return $method->invokeArgs($object, $parameters);
    }

    public function testValidTelemetryPayloadProcessed(): void
    {
        $service = $this->createService();

        $topic = 'sensors/sensor-abc/telemetry';
        $messageData = [
            'temperature' => ['value' => 25.5, 'unit' => 'C'],
            'humidity' => ['value' => 60, 'unit' => '%'],
        ];
        $checksum = hash('sha256', json_encode($messageData));
        $messageJson = json_encode([
            'messageId' => '550e8400-e29b-41d4-a716-446655440000',
            'timestamp' => '2024-01-15T10:30:00+00:00',
            'data' => $messageData,
            'checksum' => $checksum,
        ], JSON_THROW_ON_ERROR);

        $payload = new MqttTelemetryPayload();
        $payload->messageId = '550e8400-e29b-41d4-a716-446655440000';
        $payload->timestamp = '2024-01-15T10:30:00+00:00';
        $payload->data = $messageData;
        $payload->checksum = $checksum;

        $this->serializer
            ->expects($this->once())
            ->method('deserialize')
            ->with($messageJson, MqttTelemetryPayload::class, 'json')
            ->willReturn($payload);

        $this->validator
            ->expects($this->once())
            ->method('validate')
            ->with($payload)
            ->willReturn(new ConstraintViolationList());

        // Mock normalization for both data types
        $this->dataNormalisationService
            ->expects($this->exactly(2))
            ->method('normalizeReading')
            ->willReturnCallback(function (string $dataType, array $reading) {
                return [
                    'data_type' => $dataType,
                    'value' => (float) $reading['value'],
                    'unit' => $dataType === 'temperature' ? 'C' : '%',
                ];
            });

        // Alert service should be called for each data type
        $this->sensorAlertService
            ->expects($this->exactly(2))
            ->method('checkAndTriggerAlert')
            ->withConsecutive(
                ['sensor-abc', 'temperature', 25.5],
                ['sensor-abc', 'humidity', 60.0]
            );

        // Data should be written to InfluxDB
        $this->influxDBService
            ->expects($this->once())
            ->method('writeData')
            ->with($this->callback(function (array $pointData) {
                return count($pointData) === 2
                    && $pointData[0]['tags']['sensor_id'] === 'sensor-abc';
            }));

        $this->logger
            ->expects($this->once())
            ->method('info')
            ->with(
                'Successfully processed and stored telemetry data.',
                $this->callback(fn($ctx) => $ctx['sensor_id'] === 'sensor-abc' && $ctx['points'] === 2)
            );

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }

    public function testInvalidJsonLogsError(): void
    {
        $service = $this->createService();

        $topic = 'sensors/sensor-abc/telemetry';
        $invalidJson = 'not valid json {{{';

        $this->serializer
            ->expects($this->once())
            ->method('deserialize')
            ->willThrowException(new \Exception('Syntax error'));

        $this->logger
            ->expects($this->once())
            ->method('error')
            ->with(
                'Failed to process telemetry message.',
                $this->callback(fn($ctx) => $ctx['sensor_id'] === 'sensor-abc')
            );

        // Data should NOT be written
        $this->influxDBService
            ->expects($this->never())
            ->method('writeData');

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $invalidJson]);
    }

    public function testChecksumMismatchLogsError(): void
    {
        $service = $this->createService();

        $topic = 'sensors/sensor-abc/telemetry';
        $messageData = ['temperature' => ['value' => 25.5, 'unit' => 'C']];
        $wrongChecksum = 'wrong_checksum_value_1234567890abcdef';

        $payload = new MqttTelemetryPayload();
        $payload->messageId = '550e8400-e29b-41d4-a716-446655440000';
        $payload->timestamp = '2024-01-15T10:30:00+00:00';
        $payload->data = $messageData;
        $payload->checksum = $wrongChecksum;

        $messageJson = json_encode([
            'messageId' => $payload->messageId,
            'timestamp' => $payload->timestamp,
            'data' => $messageData,
            'checksum' => $wrongChecksum,
        ]);

        $this->serializer
            ->expects($this->once())
            ->method('deserialize')
            ->willReturn($payload);

        $this->logger
            ->expects($this->once())
            ->method('error')
            ->with(
                'Failed to process telemetry message.',
                $this->callback(fn($ctx) => str_contains($ctx['error'], 'checksum mismatch'))
            );

        $this->influxDBService
            ->expects($this->never())
            ->method('writeData');

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }

    public function testValidationFailureLogsError(): void
    {
        $service = $this->createService();

        $topic = 'sensors/sensor-abc/telemetry';
        $messageData = ['temperature' => ['value' => 25.5, 'unit' => 'C']];
        $checksum = hash('sha256', json_encode($messageData));

        $payload = new MqttTelemetryPayload();
        $payload->messageId = '550e8400-e29b-41d4-a716-446655440000';
        $payload->timestamp = '2024-01-15T10:30:00+00:00';
        $payload->data = $messageData;
        $payload->checksum = $checksum;

        $messageJson = json_encode([
            'messageId' => $payload->messageId,
            'timestamp' => $payload->timestamp,
            'data' => $messageData,
            'checksum' => $checksum,
        ]);

        $this->serializer
            ->expects($this->once())
            ->method('deserialize')
            ->willReturn($payload);

        // Create a violation list with one violation
        $violation = $this->createMock(\Symfony\Component\Validator\ConstraintViolationInterface::class);
        $violations = new ConstraintViolationList([$violation]);

        $this->validator
            ->expects($this->once())
            ->method('validate')
            ->willReturn($violations);

        $this->logger
            ->expects($this->once())
            ->method('error')
            ->with(
                'Failed to process telemetry message.',
                $this->callback(fn($ctx) => str_contains($ctx['error'], 'validation failed'))
            );

        $this->influxDBService
            ->expects($this->never())
            ->method('writeData');

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }

    public function testAlertServiceCalledOnDataIngestion(): void
    {
        $service = $this->createService();

        $topic = 'sensors/sensor-xyz/telemetry';
        $messageData = ['temperature' => ['value' => 35.0, 'unit' => 'C']];
        $checksum = hash('sha256', json_encode($messageData));

        $payload = new MqttTelemetryPayload();
        $payload->messageId = '550e8400-e29b-41d4-a716-446655440001';
        $payload->timestamp = '2024-01-15T11:00:00+00:00';
        $payload->data = $messageData;
        $payload->checksum = $checksum;

        $messageJson = json_encode([
            'messageId' => $payload->messageId,
            'timestamp' => $payload->timestamp,
            'data' => $messageData,
            'checksum' => $checksum,
        ]);

        $this->serializer->method('deserialize')->willReturn($payload);
        $this->validator->method('validate')->willReturn(new ConstraintViolationList());

        $this->dataNormalisationService
            ->expects($this->once())
            ->method('normalizeReading')
            ->with('temperature', ['value' => 35.0, 'unit' => 'C'])
            ->willReturn([
                'data_type' => 'temperature',
                'value' => 35.0,
                'unit' => 'C',
            ]);

        // Alert service MUST be called with the correct parameters
        $this->sensorAlertService
            ->expects($this->once())
            ->method('checkAndTriggerAlert')
            ->with('sensor-xyz', 'temperature', 35.0);

        $this->influxDBService->method('writeData');

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }

    public function testNormalizationReturnsNullSkipsDataPoint(): void
    {
        $service = $this->createService();

        $topic = 'sensors/sensor-abc/telemetry';
        $messageData = [
            'unknown_type' => ['value' => 100, 'unit' => 'X'],
            'temperature' => ['value' => 25.0, 'unit' => 'C'],
        ];
        $checksum = hash('sha256', json_encode($messageData));

        $payload = new MqttTelemetryPayload();
        $payload->messageId = '550e8400-e29b-41d4-a716-446655440002';
        $payload->timestamp = '2024-01-15T12:00:00+00:00';
        $payload->data = $messageData;
        $payload->checksum = $checksum;

        $messageJson = json_encode([
            'messageId' => $payload->messageId,
            'timestamp' => $payload->timestamp,
            'data' => $messageData,
            'checksum' => $checksum,
        ]);

        $this->serializer->method('deserialize')->willReturn($payload);
        $this->validator->method('validate')->willReturn(new ConstraintViolationList());

        // First call returns null (unknown type), second returns valid data
        $this->dataNormalisationService
            ->expects($this->exactly(2))
            ->method('normalizeReading')
            ->willReturnOnConsecutiveCalls(
                null, // unknown_type skipped
                ['data_type' => 'temperature', 'value' => 25.0, 'unit' => 'C']
            );

        // Alert service only called for the valid reading
        $this->sensorAlertService
            ->expects($this->once())
            ->method('checkAndTriggerAlert')
            ->with('sensor-abc', 'temperature', 25.0);

        // Only one point should be written
        $this->influxDBService
            ->expects($this->once())
            ->method('writeData')
            ->with($this->callback(fn($points) => count($points) === 1));

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }

    public function testEmptyDataDoesNotWriteToInflux(): void
    {
        $service = $this->createService();

        $topic = 'sensors/sensor-abc/telemetry';
        $messageData = ['unknown_type' => ['value' => 100, 'unit' => 'X']];
        $checksum = hash('sha256', json_encode($messageData));

        $payload = new MqttTelemetryPayload();
        $payload->messageId = '550e8400-e29b-41d4-a716-446655440003';
        $payload->timestamp = '2024-01-15T13:00:00+00:00';
        $payload->data = $messageData;
        $payload->checksum = $checksum;

        $messageJson = json_encode([
            'messageId' => $payload->messageId,
            'timestamp' => $payload->timestamp,
            'data' => $messageData,
            'checksum' => $checksum,
        ]);

        $this->serializer->method('deserialize')->willReturn($payload);
        $this->validator->method('validate')->willReturn(new ConstraintViolationList());

        // All readings fail normalization
        $this->dataNormalisationService
            ->method('normalizeReading')
            ->willReturn(null);

        // Should NOT write to InfluxDB when no valid points
        $this->influxDBService
            ->expects($this->never())
            ->method('writeData');

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }

    public function testInvalidTopicWithoutSensorIdLogsWarning(): void
    {
        $service = $this->createService();

        $topic = 'sensors//telemetry'; // Missing sensor ID
        $messageJson = '{}';

        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                'Received message on invalid telemetry topic.',
                ['topic' => $topic]
            );

        $this->serializer
            ->expects($this->never())
            ->method('deserialize');

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }

    public function testMultipleDataTypesProcessedCorrectly(): void
    {
        $service = $this->createService();

        $topic = 'sensors/multi-sensor/telemetry';
        $messageData = [
            'temperature' => ['value' => 22.5, 'unit' => 'C'],
            'humidity' => ['value' => 55, 'unit' => '%'],
            'pressure' => ['value' => 1013.25, 'unit' => 'hPa'],
        ];
        $checksum = hash('sha256', json_encode($messageData));

        $payload = new MqttTelemetryPayload();
        $payload->messageId = '550e8400-e29b-41d4-a716-446655440004';
        $payload->timestamp = '2024-01-15T14:00:00+00:00';
        $payload->data = $messageData;
        $payload->checksum = $checksum;

        $messageJson = json_encode([
            'messageId' => $payload->messageId,
            'timestamp' => $payload->timestamp,
            'data' => $messageData,
            'checksum' => $checksum,
        ]);

        $this->serializer->method('deserialize')->willReturn($payload);
        $this->validator->method('validate')->willReturn(new ConstraintViolationList());

        $this->dataNormalisationService
            ->method('normalizeReading')
            ->willReturnCallback(function (string $dataType, array $reading) {
                return [
                    'data_type' => $dataType,
                    'value' => (float) $reading['value'],
                    'unit' => match ($dataType) {
                        'temperature' => 'C',
                        'humidity' => '%',
                        'pressure' => 'hPa',
                        default => '',
                    },
                ];
            });

        // All three data types should trigger alert checks
        $this->sensorAlertService
            ->expects($this->exactly(3))
            ->method('checkAndTriggerAlert');

        // All three points should be written
        $this->influxDBService
            ->expects($this->once())
            ->method('writeData')
            ->with($this->callback(fn($points) => count($points) === 3));

        $this->invokePrivateMethod($service, 'handleTelemetryMessage', [$topic, $messageJson]);
    }
}
