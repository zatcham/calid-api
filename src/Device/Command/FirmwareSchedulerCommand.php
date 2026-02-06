<?php

declare(strict_types=1);

namespace App\Device\Command;

use App\Device\Service\FirmwareScheduler;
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
        private readonly FirmwareScheduler $scheduler,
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

        $io->writeln(sprintf('Triggering staged rollout starting at %d%% for version %s', $stage, $version));
        $result = $this->scheduler->run($version, $stage);

        foreach ($result['summary'] as $stageResult) {
            $io->writeln(sprintf(
                'Stage %d%% -> dispatched %d, rolled back %d',
                $stageResult['stage'],
                $stageResult['dispatched'],
                $stageResult['rolled_back']
            ));
        }

        return Command::SUCCESS;
    }
}
