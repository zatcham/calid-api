<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device;

use App\Device\Entity\Device;
use App\Device\Entity\FirmwareRelease;
use App\Device\Repository\DeviceRepository;
use App\Device\Service\DeviceCommandService;
use App\Device\Service\FirmwareRolloutService;
use App\Device\Service\FirmwareService;
use Doctrine\ORM\EntityManagerInterface;
use PhpMqtt\Client\MqttClient;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FirmwareRolloutServiceTest extends TestCase
{
    private MockObject&DeviceRepository $deviceRepository;
    private MockObject&DeviceCommandService $commandService;
    private MockObject&FirmwareService $firmwareService;
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&LoggerInterface $logger;
    private MockObject&MqttClient $mqttClient;

    private FirmwareRolloutService $service;

    protected function setUp(): void
    {
        $this->deviceRepository = $this->createMock(DeviceRepository::class);
        $this->commandService = $this->createMock(DeviceCommandService::class);
        $this->firmwareService = $this->createMock(FirmwareService::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->mqttClient = $this->createMock(MqttClient::class);

        $this->service = new FirmwareRolloutService(
            $this->deviceRepository,
            $this->commandService,
            $this->firmwareService,
            $this->entityManager,
            $this->logger,
            $this->mqttClient,
        );
    }

    public function testDispatchesExpectedDevicesForStage(): void
    {
        $release = (new FirmwareRelease())
            ->setVersion('1.2.3')
            ->setFilePath('/tmp/fw.bin')
            ->setChecksum('abc');

        $devices = [];
        for ($i = 0; $i < 10; ++$i) {
            $device = (new Device())
                ->setTargetFirmwareVersion('1.2.3')
                ->setMqttClientId('dev-' . $i)
                ->setOtaStatus('scheduled');
            $devices[] = $device;
        }

        $this->deviceRepository
            ->expects($this->once())
            ->method('findBy')
            ->with(['targetFirmwareVersion' => '1.2.3'])
            ->willReturn($devices);

        $this->commandService
            ->expects($this->once())
            ->method('generateFirmwareUpdateCommand')
            ->willReturn(['cmd' => 'firmware']);

        $this->firmwareService
            ->expects($this->once())
            ->method('resolveDownloadUrl')
            ->willReturn('http://example/fw.bin');

        $this->mqttClient
            ->expects($this->once())
            ->method('publish');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $dispatched = $this->service->rolloutStage($release, 10);

        $this->assertSame(1, $dispatched);
        $this->assertSame('in_progress', $devices[0]->getOtaStatus());
        $this->assertSame(0, $devices[0]->getOtaProgress());
    }

    public function testInvalidStageThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $release = (new FirmwareRelease())
            ->setVersion('1.0.0')
            ->setFilePath('/tmp/fw.bin')
            ->setChecksum('abc');

        $this->deviceRepository->method('findBy')->willReturn([]);

        $this->service->rolloutStage($release, 25);
    }
}
