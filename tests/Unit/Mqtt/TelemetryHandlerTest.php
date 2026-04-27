<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mqtt;

use App\Alerts\Service\SensorAlertService;
use App\Mqtt\DTO\MqttTelemetryPayload;
use App\Mqtt\Service\TelemetryHandler;
use App\Shared\Realtime\RealtimeHubInterface;
use App\Shared\Service\DataNormalisationService;
use App\Shared\Service\InfluxDBService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class TelemetryHandlerTest extends TestCase
{
    private MockObject&SerializerInterface $serializer;
    private MockObject&ValidatorInterface $validator;
    private MockObject&DataNormalisationService $dataNormalisationService;
    private MockObject&SensorAlertService $sensorAlertService;
    private MockObject&InfluxDBService $influxDBService;
    private MockObject&LoggerInterface $logger;
    private MockObject&RealtimeHubInterface $realtimeHub;

    private TelemetryHandler $handler;

    protected function setUp(): void
    {
        $this->serializer = $this->createMock(SerializerInterface::class);
        $this->validator = $this->createMock(ValidatorInterface::class);
        $this->dataNormalisationService = $this->createMock(DataNormalisationService::class);
        $this->sensorAlertService = $this->createMock(SensorAlertService::class);
        $this->influxDBService = $this->createMock(InfluxDBService::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->realtimeHub = $this->createMock(RealtimeHubInterface::class);

        $this->handler = new TelemetryHandler(
            $this->serializer,
            $this->validator,
            $this->dataNormalisationService,
            $this->sensorAlertService,
            $this->influxDBService,
            $this->logger,
            $this->realtimeHub,
        );
    }

    public function testHandleSuccess(): void
    {
        $topic = 'sensors/device_123/telemetry';

        $dataPayload = ['temp' => ['value' => 25.0, 'unit' => 'C']];
        $payload = new MqttTelemetryPayload();
        $payload->data = $dataPayload;
        $payload->timestamp = '2023-01-01T12:00:00Z';
        $payload->messageId = 'msg_1';
        $payload->checksum = hash('sha256', json_encode($dataPayload));

        $message = json_encode([
            'data' => $dataPayload,
            'timestamp' => $payload->timestamp,
            'messageId' => $payload->messageId,
            'checksum' => $payload->checksum,
        ]);

        $this->serializer->method('deserialize')->willReturn($payload);
        $this->validator->method('validate')->willReturn(new ConstraintViolationList());

        $this->dataNormalisationService->method('normaliseReading')
            ->willReturn(['value' => 25.0, 'unit' => 'C']);

        $this->sensorAlertService->expects($this->once())
            ->method('checkAndTriggerAlert')
            ->with('device_123', 'temp', 25.0);

        $this->influxDBService->expects($this->once())
            ->method('writeData');

        $result = $this->handler->handle($topic, $message);
        $this->assertEquals('msg_1', $result);
    }

    public function testHandleChecksumMismatch(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Payload checksum mismatch');

        $topic = 'sensors/device_123/telemetry';
        $message = '{}';

        $dataPayload = ['temp' => ['value' => 25.0, 'unit' => 'C']];
        $payload = new MqttTelemetryPayload();
        $payload->data = $dataPayload;
        $payload->checksum = 'invalid_hash';

        $this->serializer->method('deserialize')->willReturn($payload);

        $this->handler->handle($topic, $message);
    }

    public function testHandleValidationFailure(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Payload validation failed');

        $topic = 'sensors/device_123/telemetry';
        $message = '{}';

        $dataPayload = ['temp' => ['value' => 25.0, 'unit' => 'C']];
        $payload = new MqttTelemetryPayload();
        $payload->data = $dataPayload;
        $payload->checksum = hash('sha256', json_encode($dataPayload));

        $this->serializer->method('deserialize')->willReturn($payload);

        // Mock validation violation
        $violationList = $this->createMock(\Symfony\Component\Validator\ConstraintViolationListInterface::class);
        $violationList->method('count')->willReturn(1);
        $violationList->method('__toString')->willReturn('Error');

        $this->validator->method('validate')->willReturn($violationList);

        $this->handler->handle($topic, $message);
    }
}
