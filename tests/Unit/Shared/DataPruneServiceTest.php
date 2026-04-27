<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Entity\RetentionPolicy;
use App\Shared\Repository\RetentionPolicyRepository;
use App\Shared\Service\DataPruneService;
use App\Shared\Service\InfluxDBService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DataPruneServiceTest extends TestCase
{
    private MockObject&InfluxDBService $influx;
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&RetentionPolicyRepository $policyRepository;

    protected function setUp(): void
    {
        $this->influx = $this->createMock(InfluxDBService::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->policyRepository = $this->createMock(RetentionPolicyRepository::class);
    }

    public function testPruneUsesRetentionPolicies(): void
    {
        $policy = (new RetentionPolicy())
            ->setDataType('temperature')
            ->setRetentionDays(30);

        $this->policyRepository
            ->expects($this->once())
            ->method('findAll')
            ->willReturn([$policy]);

        $this->influx
            ->expects($this->once())
            ->method('deleteRange')
            ->with(
                $this->callback(fn($start) => $start instanceof \DateTimeInterface),
                $this->callback(fn($stop) => $stop instanceof \DateTimeInterface),
                '_measurement="sensor_telemetry" AND data_type="temperature"'
            );

        $service = new DataPruneService($this->influx, $this->entityManager, $this->policyRepository);
        $service->pruneData();
    }

    public function testDeleteUserDataBuildsPredicate(): void
    {
        $user = new User();

        $sensor = new \App\Sensor\Entity\Sensor();
        $sensor->setUniqueId('sensor-1');

        $sensorRepo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $sensorRepo->method('findBy')->willReturn([$sensor]);

        $this->entityManager
            ->method('getRepository')
            ->with(\App\Sensor\Entity\Sensor::class)
            ->willReturn($sensorRepo);

        $this->policyRepository->method('findAll')->willReturn([]);

        $this->influx
            ->expects($this->once())
            ->method('deleteRange')
            ->with(
                $this->callback(fn($start) => $start instanceof \DateTimeInterface),
                $this->callback(fn($stop) => $stop instanceof \DateTimeInterface),
                '_measurement="sensor_telemetry" AND ((sensor_id="sensor-1"))'
            );

        $service = new DataPruneService($this->influx, $this->entityManager, $this->policyRepository);
        $service->deleteUserData($user, null);
    }
}
