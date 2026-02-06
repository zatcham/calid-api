<?php

declare(strict_types=1);

namespace App\Device\Command;

use App\Device\Repository\DeviceRepository;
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

#[AsCommand(name: 'app:firmware:rollback', description: 'Rollback devices to stable firmware')]
class FirmwareRollbackCommand extends Command
{
    public function __construct(
        private readonly FirmwareService $firmwareService,
        private readonly DeviceRepository $deviceRepository,
        private readonly DeviceCommandService $commandService,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly ?MqttClient $mqttClient = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('device_ids', InputArgument::IS_ARRAY, 'Device IDs to rollback (space separated)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ids = $input->getArgument('device_ids');
        if (empty($ids)) {
            $io->error('At least one device id required');
            return Command::FAILURE;
        }

        $stable = $this->firmwareService->getStableRelease();
        if (!$stable) {
            $io->error('No stable firmware to rollback to.');
            return Command::FAILURE;
        }

        $devices = $this->deviceRepository->findBy(['id' => $ids]);
        foreach ($devices as $device) {
            $this->firmwareService->rollbackToStable($device);
            $payload = $this->commandService->generateFirmwareUpdateCommand(
                $this->firmwareService->resolveDownloadUrl($stable),
                $stable->getVersion()
            );

            $topic = sprintf('devices/%s/commands', $device->getMqttClientId());
            if ($this->mqttClient) {
                $this->mqttClient->publish($topic, json_encode($payload, JSON_THROW_ON_ERROR));
            }

            $this->logger->info('Firmware rollback command queued', [
                'device' => $device->getMqttClientId(),
                'version' => $stable->getVersion(),
                'topic' => $topic,
            ]);

            $device->setOtaStatus('scheduled');
        }

        $this->entityManager->flush();
        $io->success(sprintf('Rollback scheduled for %d devices', count($devices)));
        return Command::SUCCESS;
    }
}
