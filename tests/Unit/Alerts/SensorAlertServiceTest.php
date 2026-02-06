<?php

declare(strict_types=1);

namespace App\Tests\Unit\Alerts;

use App\Alerts\Entity\AlertCondition;
use App\Alerts\Entity\SensorAlert;
use App\Alerts\Repository\AlertConditionRepository;
use App\Alerts\Service\AlertDslEvaluator;
use App\Alerts\Service\SensorAlertService;
use App\Notification\Service\NotificationDispatchService;
use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Service\InfluxDBService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SensorAlertServiceTest extends TestCase
{
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&AlertConditionRepository $alertConditionRepository;
    private MockObject&SensorRepository $sensorRepository;
    private MockObject&NotificationDispatchService $notificationDispatchService;
    private MockObject&InfluxDBService $influxDBService;
    private MockObject&LoggerInterface $logger;
    private MockObject&AlertDslEvaluator $dslEvaluator;

    private SensorAlertService $sensorAlertService;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->alertConditionRepository = $this->createMock(AlertConditionRepository::class);
        $this->sensorRepository = $this->createMock(SensorRepository::class);
        $this->notificationDispatchService = $this->createMock(NotificationDispatchService::class);
        $this->influxDBService = $this->createMock(InfluxDBService::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->dslEvaluator = $this->createMock(AlertDslEvaluator::class);

        $this->sensorAlertService = new SensorAlertService(
            $this->entityManager,
            $this->alertConditionRepository,
            $this->sensorRepository,
            $this->notificationDispatchService,
            $this->influxDBService,
            $this->logger,
            $this->dslEvaluator,
        );
    }

    public function testShouldAlertAboveThreshold(): void
    {
        $sensor = $this->createSensor();
        $user = $this->createUser();
        $sensor->setUser($user);

        $condition = $this->createCondition('above', 25.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'sensor-123'])
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        // Expect alert to be triggered (value 30 > threshold 25)
        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(SensorAlert::class));

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->notificationDispatchService
            ->expects($this->once())
            ->method('dispatchAlertNotification');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testShouldNotAlertBelowThreshold(): void
    {
        $sensor = $this->createSensor();
        $condition = $this->createCondition('above', 25.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'sensor-123'])
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        // Expect NO alert (value 20 < threshold 25)
        $this->entityManager
            ->expects($this->never())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 20.0);
    }

    public function testShouldAlertBelowThreshold(): void
    {
        $sensor = $this->createSensor();
        $user = $this->createUser();
        $sensor->setUser($user);

        $condition = $this->createCondition('below', 10.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'sensor-123'])
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        // Expect alert (value 5 < threshold 10)
        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(SensorAlert::class));

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 5.0);
    }

    public function testDisabledConditionSkipped(): void
    {
        $sensor = $this->createSensor();
        $condition = $this->createCondition('above', 25.0, 'temperature', false); // disabled

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'sensor-123'])
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        // Disabled condition should not trigger alert even if value exceeds threshold
        $this->entityManager
            ->expects($this->never())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testDataTypeMismatchSkipped(): void
    {
        $sensor = $this->createSensor();
        $condition = $this->createCondition('above', 25.0, 'humidity', true); // expects humidity

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'sensor-123'])
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        // Wrong data type should not trigger alert
        $this->entityManager
            ->expects($this->never())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testDslExpressionEvaluated(): void
    {
        $sensor = $this->createSensor();
        $user = $this->createUser();
        $sensor->setUser($user);

        $condition = $this->createCondition('above', 0.0, 'temperature', true);
        $condition->setDslExpression('temperature > 25');

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'sensor-123'])
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        // DSL evaluator should be called
        $this->dslEvaluator
            ->expects($this->once())
            ->method('evaluate')
            ->with('temperature > 25', ['temperature' => 30.0])
            ->willReturn(true);

        // Alert should be triggered
        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(SensorAlert::class));

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testDslExpressionReturnsFalse(): void
    {
        $sensor = $this->createSensor();
        $condition = $this->createCondition('above', 0.0, 'temperature', true);
        $condition->setDslExpression('temperature > 50');

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'sensor-123'])
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        // DSL evaluator returns false
        $this->dslEvaluator
            ->expects($this->once())
            ->method('evaluate')
            ->with('temperature > 50', ['temperature' => 30.0])
            ->willReturn(false);

        // No alert should be triggered
        $this->entityManager
            ->expects($this->never())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testAlertTriggeredPersistsEntity(): void
    {
        $sensor = $this->createSensor();
        $user = $this->createUser();
        $sensor->setUser($user);

        $condition = $this->createCondition('above', 25.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->willReturn([$condition]);

        // Verify SensorAlert is persisted with correct data
        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (SensorAlert $alert) use ($sensor, $condition) {
                return $alert->getSensor() === $sensor
                    && $alert->getAlertCondition() === $condition
                    && str_contains($alert->getMessage(), 'Test Sensor')
                    && $alert->getCreatedAt() !== null;
            }));

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testNotificationDispatched(): void
    {
        $sensor = $this->createSensor();
        $user = $this->createUser();
        $sensor->setUser($user);

        $condition = $this->createCondition('above', 25.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->willReturn([$condition]);

        // Verify notification is dispatched with correct parameters
        $this->notificationDispatchService
            ->expects($this->once())
            ->method('dispatchAlertNotification')
            ->with(
                $user,
                $this->isInstanceOf(SensorAlert::class),
                'fa fa-exclamation-circle',
                'warning',
                false
            );

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testNoNotificationWhenNoUser(): void
    {
        $sensor = $this->createSensor();
        // No user set on sensor

        $condition = $this->createCondition('above', 25.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->willReturn($sensor);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->willReturn([$condition]);

        // Alert should be persisted
        $this->entityManager
            ->expects($this->once())
            ->method('persist');

        // But notification should NOT be dispatched (no user)
        $this->notificationDispatchService
            ->expects($this->never())
            ->method('dispatchAlertNotification');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    public function testSensorNotFoundDoesNothing(): void
    {
        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['unique_id' => 'unknown-sensor'])
            ->willReturn(null);

        $this->entityManager
            ->expects($this->once())
            ->method('getRepository')
            ->with(Sensor::class)
            ->willReturn($sensorRepository);

        $this->alertConditionRepository
            ->expects($this->never())
            ->method('findBySensor');

        $this->entityManager
            ->expects($this->never())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert('unknown-sensor', 'temperature', 30.0);
    }

    public function testEqualCondition(): void
    {
        $sensor = $this->createSensor();
        $user = $this->createUser();
        $sensor->setUser($user);

        $condition = $this->createCondition('equal', 25.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository->method('findOneBy')->willReturn($sensor);
        $this->entityManager->method('getRepository')->willReturn($sensorRepository);
        $this->alertConditionRepository->method('findBySensor')->willReturn([$condition]);

        // Value close to threshold (within 0.001) should trigger
        $this->entityManager
            ->expects($this->once())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 25.0005);
    }

    public function testMultipleConditionsTriggersMultipleAlerts(): void
    {
        $sensor = $this->createSensor();
        $user = $this->createUser();
        $sensor->setUser($user);

        $condition1 = $this->createCondition('above', 25.0, 'temperature', true);
        $condition2 = $this->createCondition('above', 20.0, 'temperature', true);

        $sensorRepository = $this->createMock(EntityRepository::class);
        $sensorRepository->method('findOneBy')->willReturn($sensor);
        $this->entityManager->method('getRepository')->willReturn($sensorRepository);
        $this->alertConditionRepository->method('findBySensor')->willReturn([$condition1, $condition2]);

        // Both conditions should trigger (30 > 25 and 30 > 20)
        $this->entityManager
            ->expects($this->exactly(2))
            ->method('persist');

        $this->entityManager
            ->expects($this->exactly(2))
            ->method('flush');

        $this->sensorAlertService->checkAndTriggerAlert('sensor-123', 'temperature', 30.0);
    }

    private function createSensor(): Sensor
    {
        $sensor = new Sensor();
        $sensor->setUniqueId('sensor-123');
        $sensor->setName('Test Sensor');
        $sensor->setStatus('online');

        return $sensor;
    }

    private function createUser(): User
    {
        $user = new User();
        $ref = new \ReflectionClass($user);
        $prop = $ref->getProperty('id');
        $prop->setAccessible(true);
        $prop->setValue($user, 1);

        $user->setEmail('test@example.com');
        $user->setFirstName('Test');
        $user->setLastName('User');

        return $user;
    }

    private function createCondition(
        string $conditionType,
        float $threshold,
        string $dataType,
        bool $enabled
    ): AlertCondition {
        $condition = new AlertCondition();
        $condition->setCondition($conditionType);
        $condition->setThreshold($threshold);
        $condition->setDataType($dataType);
        $condition->setEnabled($enabled);

        return $condition;
    }
}
