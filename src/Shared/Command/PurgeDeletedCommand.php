<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\Service\ArchivalService;
use App\Shared\Service\SoftDeleteService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:purge-deleted',
    description: 'Purge soft-deleted records older than threshold',
)]
class PurgeDeletedCommand extends Command
{
    public function __construct(
        private readonly SoftDeleteService $softDeleteService,
        private readonly ArchivalService $archivalService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('entity', null, InputOption::VALUE_REQUIRED, 'Entity class to purge (e.g., App\\User\\Entity\\User)')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Purge records deleted more than X days ago', '90')
            ->addOption('archive', null, InputOption::VALUE_NONE, 'Archive records before purging')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be purged without actually purging')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Process all soft-deletable entities');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $entityClass = $input->getOption('entity');
        $days = (int) $input->getOption('days');
        $archive = $input->getOption('archive');
        $dryRun = $input->getOption('dry-run');
        $all = $input->getOption('all');

        if (!$entityClass && !$all) {
            $io->error('You must specify either --entity or --all');

            return Command::FAILURE;
        }

        if ($days < 1) {
            $io->error('Days must be at least 1');

            return Command::FAILURE;
        }

        if ($dryRun) {
            $io->note('Running in dry-run mode - no changes will be made');
        }

        if ($all) {
            return $this->processAllEntities($io, $days, $archive, $dryRun);
        }

        return $this->processEntity($io, $entityClass, $days, $archive, $dryRun);
    }

    private function processAllEntities(SymfonyStyle $io, int $days, bool $archive, bool $dryRun): int
    {
        $candidates = $this->archivalService->getArchivalCandidates();

        if (empty($candidates)) {
            $io->success('No records found for archival/purge');

            return Command::SUCCESS;
        }

        $io->title('Archival Candidates');
        $rows = [];
        foreach ($candidates as $entityClass => $count) {
            $rows[] = [$entityClass, $count];
        }
        $io->table(['Entity Class', 'Count'], $rows);

        if ($dryRun) {
            $io->note('Dry run complete - no changes made');

            return Command::SUCCESS;
        }

        $totalPurged = 0;
        $totalArchived = 0;

        foreach ($candidates as $entityClass => $count) {
            $result = $this->processSingleEntity($io, $entityClass, $days, $archive);
            $totalPurged += $result['purged'];
            $totalArchived += $result['archived'];
        }

        $io->success(sprintf('Processed all entities: %d archived, %d purged', $totalArchived, $totalPurged));

        return Command::SUCCESS;
    }

    private function processEntity(SymfonyStyle $io, string $entityClass, int $days, bool $archive, bool $dryRun): int
    {
        if (!class_exists($entityClass)) {
            $io->error(sprintf('Entity class "%s" does not exist', $entityClass));

            return Command::FAILURE;
        }

        $threshold = new \DateTimeImmutable(sprintf('-%d days', $days));
        $io->info(sprintf('Processing %s - records deleted before %s', $entityClass, $threshold->format('Y-m-d H:i:s')));

        if ($dryRun) {
            $deleted = $this->softDeleteService->findDeleted($entityClass);
            $oldRecords = array_filter($deleted, fn ($entity) => $entity->getDeletedAt() < $threshold);

            $io->info(sprintf('Would purge %d records', count($oldRecords)));

            return Command::SUCCESS;
        }

        $result = $this->processSingleEntity($io, $entityClass, $days, $archive);

        $io->success(sprintf('Processed: %d archived, %d purged', $result['archived'], $result['purged']));

        return Command::SUCCESS;
    }

    /**
     * @return array{archived: int, purged: int}
     */
    private function processSingleEntity(SymfonyStyle $io, string $entityClass, int $days, bool $archive): array
    {
        $archived = 0;
        $purged = 0;

        if ($archive) {
            $result = $this->archivalService->archiveOldRecords($entityClass, $days);
            $archived = $result->archived;
            $purged = $result->archived; // Archiving also removes from DB

            if ($result->archivePath) {
                $io->info(sprintf('Archived to: %s', $result->archivePath));
            }

            if ($result->hasErrors()) {
                foreach ($result->errors as $error) {
                    $io->warning($error);
                }
            }
        } else {
            $threshold = new \DateTimeImmutable(sprintf('-%d days', $days));
            $purged = $this->softDeleteService->purgeOlderThan($entityClass, $threshold);
        }

        return ['archived' => $archived, 'purged' => $purged];
    }
}
