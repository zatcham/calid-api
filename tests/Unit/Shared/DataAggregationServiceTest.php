<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Entity\RetentionPolicy;
use App\Shared\Repository\RetentionPolicyRepository;
use App\Shared\Service\DataAggregationService;
use App\Shared\Service\InfluxDBService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DataAggregationServiceTest extends TestCase
{
    private MockObject&InfluxDBService $influx;
    private MockObject&RetentionPolicyRepository $policyRepository;

    protected function setUp(): void
    {
        $this->influx = $this->createMock(InfluxDBService::class);
        $this->policyRepository = $this->createMock(RetentionPolicyRepository::class);
        $_ENV['INFLUXDB_BUCKET'] = 'bucket';
        $_ENV['INFLUXDB_ORG'] = 'org';
    }

    public function testAggregateBuildsFluxPerPolicy(): void
    {
        $policy = (new RetentionPolicy())
            ->setDataType('temperature')
            ->setRetentionDays(30)
            ->setAggregationInterval('1h');

        $this->policyRepository
            ->expects($this->once())
            ->method('findAll')
            ->willReturn([$policy]);

        $this->influx
            ->expects($this->once())
            ->method('queryData')
            ->with($this->callback(fn(string $flux) => str_contains($flux, '_measurement == "sensor_telemetry"') && str_contains($flux, 'aggregateWindow') && str_contains($flux, 'data_type == "temperature"')));

        $service = new DataAggregationService($this->influx, $this->policyRepository, 'bucket', 'org');
        $count = $service->aggregate();

        $this->assertSame(1, $count);
    }
}
