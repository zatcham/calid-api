<?php

declare(strict_types=1);

namespace App\Device\Command;

use App\Device\Repository\FirmwareReleaseRepository;
use App\Device\Service\FirmwareRollbackDetector;
use App\Device\Service\FirmwareService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:firmware:schedule', description: 'Run staged firmware rollout and rollback checks')]
class FirmwareSchedulerCommand extends Command
{
    public function __construct(
        private readonly FirmwareService $firmwareService,
        private readonly FirmwareReleaseRepository $releaseRepository,
        private readonly FirmwareRollbackDetector $rollbackDetector,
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

        // Invoke rollout for stage
        $io->writeln(sprintf('Triggering rollout stage %d%% for version %s', $stage, $version));
        $this->firmwareService->scheduleRollout($release, []);

        // Check failures and rollback if needed
        $rolledBack = $this->rollbackDetector->detectAndRollback($version);
        if ($rolledBack > 0) {
            $io->warning(sprintf('Rollback triggered for %d devices due to failure rate', $rolledBack));
        } else {
            $io->success('No rollback triggered');
        }

        return Command::SUCCESS;
    }
}
