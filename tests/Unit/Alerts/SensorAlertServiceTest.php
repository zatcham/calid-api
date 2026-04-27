<?php

namespace App\Tests\Unit\Alerts;

use App\Alerts\Entity\AlertCondition;
use App\Alerts\Repository\AlertConditionRepository;
use App\Alerts\Service\AlertDslEvaluator;
use App\Alerts\Service\SensorAlertService;
use App\Notification\Service\NotificationDispatchService;
use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorRepository;
use App\Shared\Service\InfluxDBService;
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
            'test_bucket',
        );
    }

    public function testCheckAndTriggerAlertAboveThreshold(): void
    {
        $sensorId = 'sensor_123';
        $dataType = 'temperature';
        $value = 25.5;

        $user = new \App\User\Entity\User();

        $sensor = new Sensor();
        $sensor->setUniqueId($sensorId);
        $sensor->setName('Test Sensor');
        $sensor->setUser($user);

        // Mock getting sensor
        $sensorRepo = $this->createMock(EntityRepository::class);
        $sensorRepo->method('findOneBy')->willReturn($sensor);
        $this->entityManager->method('getRepository')->with(Sensor::class)->willReturn($sensorRepo);

        // Mock conditions
        $condition = new AlertCondition();
        $condition->setEnabled(true);
        $condition->setDataType($dataType);
        $condition->setCondition('above');
        $condition->setThreshold(20.0);
        $condition->setUser($user);

        $this->alertConditionRepository
            ->expects($this->once())
            ->method('findBySensor')
            ->with($sensor)
            ->willReturn([$condition]);

        $this->dslEvaluator
            ->expects($this->once())
            ->method('evaluate')
            ->with('temperature > 20', ['temperature' => 25.5])
            ->willReturn(true);

        // Expect alert trigger
        $this->entityManager
            ->expects($this->once())
            ->method('persist');
        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->notificationDispatchService
            ->expects($this->once())
            ->method('dispatchAlertNotification');

        $this->sensorAlertService->checkAndTriggerAlert($sensorId, $dataType, $value);
    }

    public function testCheckAndTriggerAlertBelowThresholdDoesNotTrigger(): void
    {
        $sensorId = 'sensor_123';
        $dataType = 'temperature';
        $value = 15.0;

        $sensor = new Sensor();
        $sensor->setUniqueId($sensorId);

        $sensorRepo = $this->createMock(EntityRepository::class);
        $sensorRepo->method('findOneBy')->willReturn($sensor);
        $this->entityManager->method('getRepository')->with(Sensor::class)->willReturn($sensorRepo);

        $condition = new AlertCondition();
        $condition->setEnabled(true);
        $condition->setDataType($dataType);
        $condition->setCondition('above');
        $condition->setThreshold(20.0);
        $condition->setUser(new \App\User\Entity\User());

        $this->alertConditionRepository
            ->method('findBySensor')
            ->willReturn([$condition]);

        $this->dslEvaluator
            ->expects($this->once())
            ->method('evaluate')
            ->with('temperature > 20', ['temperature' => 15.0])
            ->willReturn(false);

        // Expect NO alert
        $this->entityManager
            ->expects($this->never())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert($sensorId, $dataType, $value);
    }

    public function testCheckAndTriggerAlertDslEvaluation(): void
    {
        $sensorId = 'sensor_dsl';
        $dataType = 'humidity';
        $value = 85.0;

        $sensor = new Sensor();
        $sensor->setUniqueId($sensorId);
        $sensor->setName('DSL Sensor');

        $sensorRepo = $this->createMock(EntityRepository::class);
        $sensorRepo->method('findOneBy')->willReturn($sensor);
        $this->entityManager->method('getRepository')->with(Sensor::class)->willReturn($sensorRepo);

        $condition = new AlertCondition();
        $condition->setEnabled(true);
        $condition->setDataType($dataType);
        $condition->setCondition('dsl');
        $condition->setThreshold(80.0);
        $condition->setDslExpression('humidity > 80');
        $condition->setUser(new \App\User\Entity\User());

        $this->alertConditionRepository
            ->method('findBySensor')
            ->willReturn([$condition]);

        $this->dslEvaluator
            ->expects($this->once())
            ->method('evaluate')
            ->with('humidity > 80', ['humidity' => 85.0])
            ->willReturn(true);

        // Expect alert
        $this->entityManager
            ->expects($this->once())
            ->method('persist');

        $this->sensorAlertService->checkAndTriggerAlert($sensorId, $dataType, $value);
    }
}
