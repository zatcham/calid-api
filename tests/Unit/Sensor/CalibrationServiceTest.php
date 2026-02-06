<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sensor;

use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorCalibrationRepository;
use App\Sensor\Service\CalibrationService;
use App\Shared\Audit\AuditLog;
use App\Shared\Audit\AuditService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CalibrationServiceTest extends TestCase
{
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&SensorCalibrationRepository $calibrationRepository;
    private MockObject&AuditService $auditService;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->calibrationRepository = $this->createMock(SensorCalibrationRepository::class);
        $this->auditService = $this->createMock(AuditService::class);
    }

    public function testAuditLoggedOnCreate(): void
    {
        $sensor = new Sensor();
        $sensor->setUser(new User());

        $this->entityManager
            ->expects($this->once())
            ->method('persist');
        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->auditService
            ->expects($this->once())
            ->method('log')
            ->with(
                $sensor->getUser(),
                AuditLog::EVENT_CREATED,
                $sensor,
                ['calibration' => [1.0, 0.5]],
                ['data_type' => 'temp']
            );

        $service = new CalibrationService(
            $this->entityManager,
            $this->calibrationRepository,
            $this->auditService,
        );

        $service->createCalibration($sensor, [1.0, 0.5], 'temp');
    }
}
