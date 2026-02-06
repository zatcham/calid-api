<?php

declare(strict_types=1);

namespace App\Device\Command;

 use App\Device\Repository\FirmwareReleaseRepository;
 use App\Device\Service\FirmwareRolloutService;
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
        private readonly FirmwareRolloutService $rolloutService,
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

        $dispatched = $this->rolloutService->rolloutStage($release, $stage);
        if ($dispatched === 0) {
            $io->warning(sprintf('No devices dispatched for stage %d%%', $stage));
            return Command::SUCCESS;
        }

        $io->success(sprintf('Scheduled firmware update for %d devices (stage %d%%)', $dispatched, $stage));
        return Command::SUCCESS;
    }
}
