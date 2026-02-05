<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\Service\SoftDeleteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:restore-deleted',
    description: 'Restore soft-deleted records',
)]
class RestoreDeletedCommand extends Command
{
    public function __construct(
        private readonly SoftDeleteService $softDeleteService,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('entity', null, InputOption::VALUE_REQUIRED, 'Entity class to restore (e.g., App\\User\\Entity\\User)')
            ->addOption('id', null, InputOption::VALUE_REQUIRED, 'ID of specific entity to restore')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Restore all deleted records of the entity type')
            ->addOption('before', null, InputOption::VALUE_REQUIRED, 'Restore records deleted before this date (Y-m-d format)')
            ->addOption('after', null, InputOption::VALUE_REQUIRED, 'Restore records deleted after this date (Y-m-d format)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be restored without actually restoring');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $entityClass = $input->getOption('entity');
        $id = $input->getOption('id');
        $all = $input->getOption('all');
        $before = $input->getOption('before');
        $after = $input->getOption('after');
        $dryRun = $input->getOption('dry-run');

        if (!$entityClass) {
            $io->error('You must specify --entity');

            return Command::FAILURE;
        }

        if (!class_exists($entityClass)) {
            $io->error(sprintf('Entity class "%s" does not exist', $entityClass));

            return Command::FAILURE;
        }

        if (!$id && !$all) {
            $io->error('You must specify either --id or --all');

            return Command::FAILURE;
        }

        if ($dryRun) {
            $io->note('Running in dry-run mode - no changes will be made');
        }

        if ($id) {
            return $this->restoreById($io, $entityClass, $id, $dryRun);
        }

        return $this->restoreAll($io, $entityClass, $before, $after, $dryRun);
    }

    private function restoreById(SymfonyStyle $io, string $entityClass, string $id, bool $dryRun): int
    {
        $deleted = $this->softDeleteService->findDeleted($entityClass);

        $entity = null;
        foreach ($deleted as $e) {
            if (method_exists($e, 'getId') && (string) $e->getId() === $id) {
                $entity = $e;
                break;
            }
        }

        if ($entity === null) {
            $io->error(sprintf('No deleted entity found with ID "%s"', $id));

            return Command::FAILURE;
        }

        $io->info(sprintf('Found deleted entity: %s (deleted at: %s)',
            $entityClass,
            $entity->getDeletedAt()->format('Y-m-d H:i:s')
        ));

        if ($dryRun) {
            $io->note('Would restore this entity');

            return Command::SUCCESS;
        }

        $this->softDeleteService->restore($entity);
        $io->success('Entity restored successfully');

        return Command::SUCCESS;
    }

    private function restoreAll(SymfonyStyle $io, string $entityClass, ?string $before, ?string $after, bool $dryRun): int
    {
        $deleted = $this->softDeleteService->findDeleted($entityClass);

        if (empty($deleted)) {
            $io->info('No deleted records found');

            return Command::SUCCESS;
        }

        // Filter by date if specified
        if ($before !== null) {
            $beforeDate = new \DateTimeImmutable($before);
            $deleted = array_filter($deleted, fn ($e) => $e->getDeletedAt() < $beforeDate);
        }

        if ($after !== null) {
            $afterDate = new \DateTimeImmutable($after);
            $deleted = array_filter($deleted, fn ($e) => $e->getDeletedAt() > $afterDate);
        }

        if (empty($deleted)) {
            $io->info('No deleted records match the specified criteria');

            return Command::SUCCESS;
        }

        $io->info(sprintf('Found %d deleted records', count($deleted)));

        // Show preview table
        $rows = [];
        foreach (array_slice($deleted, 0, 10) as $entity) {
            $id = method_exists($entity, 'getId') ? $entity->getId() : 'N/A';
            $deletedAt = $entity->getDeletedAt()->format('Y-m-d H:i:s');
            $deletedBy = $entity->getDeletedBy() ?? 'N/A';
            $rows[] = [$id, $deletedAt, $deletedBy];
        }

        if (count($deleted) > 10) {
            $rows[] = ['...', '...', '...'];
            $rows[] = [sprintf('(%d more)', count($deleted) - 10), '', ''];
        }

        $io->table(['ID', 'Deleted At', 'Deleted By'], $rows);

        if ($dryRun) {
            $io->note(sprintf('Would restore %d records', count($deleted)));

            return Command::SUCCESS;
        }

        $restored = 0;
        foreach ($deleted as $entity) {
            try {
                $this->softDeleteService->restore($entity);
                $restored++;
            } catch (\Throwable $e) {
                $io->warning(sprintf('Failed to restore entity: %s', $e->getMessage()));
            }
        }

        $io->success(sprintf('Restored %d records', $restored));

        return Command::SUCCESS;
    }
}
