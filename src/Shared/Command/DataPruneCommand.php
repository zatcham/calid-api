<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\Service\DataPruneService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:data-prune', description: 'Prune data from InfluxDB based on user plans or data types')]
class DataPruneCommand extends Command
{

    private DataPruneService $pruneService;

    public function __construct(DataPruneService $pruneService)
    {
        parent::__construct();

        $this->pruneService = $pruneService;
    }

    protected function configure()
    {
        $this
            ->setDescription('Prunes old data from InfluxDB based on user plans.')
            ->addOption('data-type', null, \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED, 'Prune only a specific data type');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);


        $dataType = $input->getOption('data-type') ?: null;
        $this->pruneService->pruneData($dataType);

        $io->success('Data pruning completed successfully.');

        return Command::SUCCESS;
    }
}
