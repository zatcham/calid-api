<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\Service\DataAggregationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:data-aggregate', description: 'Downsample old data by data type aggregation rules')]
class DataAggregateCommand extends Command
{
    public function __construct(private readonly DataAggregationService $aggregationService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('data_type', InputArgument::OPTIONAL, 'Specific data type to aggregate');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dataType = $input->getArgument('data_type') ?: null;
        $count = $this->aggregationService->aggregate($dataType);
        $io->success(sprintf('Aggregation completed for %s entries', $count));
        return Command::SUCCESS;
    }
}
