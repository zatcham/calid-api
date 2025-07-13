<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\Service\DataPruneService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:data-prune', description: 'Prune data from InfluxDB based on user plans')]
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
            ->setDescription('Prunes old data from InfluxDB based on user plans.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);


        $this->pruneService->pruneData();

        $io->success('Data pruning completed successfully.');

        return Command::SUCCESS;
    }
}
