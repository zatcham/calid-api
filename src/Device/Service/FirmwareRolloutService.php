<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Entity\Device;
use App\Device\Entity\FirmwareRelease;
use App\Device\Repository\DeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;

class FirmwareRolloutService
{
    private const VALID_STAGES = [10, 50, 100];

    public function __construct(
        private readonly DeviceRepository $deviceRepository,
        private readonly DeviceCommandService $commandService,
        private readonly FirmwareService $firmwareService,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly ?MqttClient $mqttClient = null,
    ) {
    }

    /**
     * Dispatch firmware commands to reach the requested rollout stage.
     *
     * @return int number of devices dispatched in this stage
     */
    public function rolloutStage(FirmwareRelease $release, int $stage): int
    {
        if (!in_array($stage, self::VALID_STAGES, true)) {
            throw new \InvalidArgumentException('Invalid rollout stage');
        }

        $devices = $this->deviceRepository->findBy(['targetFirmwareVersion' => $release->getVersion()]);
        if (empty($devices)) {
            return 0;
        }

        $totalTargeted = count($devices);
        $alreadyRolling = array_filter($devices, static function (Device $device): bool {
            return in_array($device->getOtaStatus(), ['in_progress', 'completed', 'rolled_back'], true);
        });

        $targetCount = (int) ceil($totalTargeted * ($stage / 100));
        $remainingToDispatch = max(0, $targetCount - count($alreadyRolling));
        if ($remainingToDispatch === 0) {
            return 0;
        }

        $scheduled = array_values(array_filter($devices, static function (Device $device): bool {
            return $device->getOtaStatus() === 'scheduled' || $device->getOtaStatus() === null;
        }));

        $selected = array_slice($scheduled, 0, $remainingToDispatch);
        foreach ($selected as $device) {
            $payload = $this->commandService->generateFirmwareUpdateCommand(
                $this->firmwareService->resolveDownloadUrl($release),
                $release->getVersion()
            );

            if ($this->mqttClient && $device->getMqttClientId()) {
                $topic = sprintf('devices/%s/commands', $device->getMqttClientId());
                $this->mqttClient->publish($topic, json_encode($payload, JSON_THROW_ON_ERROR));
            }

            $device->setOtaStatus('in_progress');
            $device->setOtaProgress(0);

            $this->logger->info('Firmware update command queued', [
                'device' => $device->getMqttClientId(),
                'version' => $release->getVersion(),
                'stage' => $stage,
            ]);
        }

        $this->entityManager->flush();

        return count($selected);
    }
}
