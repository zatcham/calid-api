<?php

declare(strict_types=1);

namespace App\Device\Command;

use App\Device\Repository\DeviceRepository;
use App\Device\Repository\FirmwareReleaseRepository;
use App\Device\Service\DeviceCommandService;
use App\Device\Service\FirmwareService;
use Doctrine\ORM\EntityManagerInterface;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:firmware:rollout', description: 'Send firmware update commands in stages')]
class FirmwareRolloutCommand extends Command
{
    public function __construct(
        private readonly FirmwareReleaseRepository $releaseRepository,
        private readonly DeviceRepository $deviceRepository,
        private readonly DeviceCommandService $commandService,
        private readonly FirmwareService $firmwareService,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly ?MqttClient $mqttClient = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('version', InputArgument::REQUIRED, 'Firmware version to roll out')
            ->addArgument('stage', InputArgument::REQUIRED, 'Stage percentage (10|50|100)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $version = $input->getArgument('version');
        $stage = (int) $input->getArgument('stage');

        $release = $this->releaseRepository->findOneBy(['version' => $version]);
        if (!$release) {
            $io->error('Firmware version not found');
            return Command::FAILURE;
        }

        $devices = $this->deviceRepository->findBy(['targetFirmwareVersion' => $version, 'otaStatus' => 'scheduled']);
        if (!$devices) {
            $io->warning('No devices scheduled for this version');
            return Command::SUCCESS;
        }

        $chunkSize = max(1, (int) ceil(count($devices) * ($stage / 100)));
        $selected = array_slice($devices, 0, $chunkSize);

        foreach ($selected as $device) {
            $payload = $this->commandService->generateFirmwareUpdateCommand(
                $this->firmwareService->resolveDownloadUrl($release),
                $version
            );

            $topic = sprintf('devices/%s/commands', $device->getMqttClientId());
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            if ($this->mqttClient) {
                $this->mqttClient->publish($topic, $json);
            }

            $this->logger->info('Firmware update command queued', [
                'device' => $device->getMqttClientId(),
                'version' => $version,
                'topic' => $topic,
            ]);

            $device->setOtaStatus('in_progress');
            $device->setOtaProgress(0);
        }

        $this->entityManager->flush();
        $io->success(sprintf('Scheduled firmware update for %d devices (stage %d%%)', count($selected), $stage));
        return Command::SUCCESS;
    }
}
