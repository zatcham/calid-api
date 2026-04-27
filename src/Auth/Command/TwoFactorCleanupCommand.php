<?php

declare(strict_types=1);

namespace App\Auth\Command;

use App\Auth\Repository\TwoFactorEmailCodeRepository;
use App\Auth\Repository\UserTrustedDeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:2fa:cleanup',
    description: 'Clean up expired 2FA data (email codes, trusted devices)',
)]
class TwoFactorCleanupCommand extends Command
{
    public function __construct(
        private readonly TwoFactorEmailCodeRepository $emailCodeRepository,
        private readonly UserTrustedDeviceRepository $trustedDeviceRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be deleted without actually deleting')
            ->addOption('email-codes', null, InputOption::VALUE_NONE, 'Only clean up expired email codes')
            ->addOption('devices', null, InputOption::VALUE_NONE, 'Only clean up expired trusted devices')
            ->addOption('audit-logs', null, InputOption::VALUE_NONE, 'Clean up old audit logs (older than 90 days)')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run');
        
        $cleanEmailCodes = $input->getOption('email-codes');
        $cleanDevices = $input->getOption('devices');
        $cleanAuditLogs = $input->getOption('audit-logs');
        
        // If no specific option, clean all
        $cleanAll = !$cleanEmailCodes && !$cleanDevices && !$cleanAuditLogs;

        $totalDeleted = 0;

        if ($cleanAll || $cleanEmailCodes) {
            $count = $this->cleanupEmailCodes($dryRun);
            $io->writeln(sprintf('%s %d expired email codes', $dryRun ? 'Would delete' : 'Deleted', $count));
            $totalDeleted += $count;
        }

        if ($cleanAll || $cleanDevices) {
            $count = $this->cleanupTrustedDevices($dryRun);
            $io->writeln(sprintf('%s %d expired trusted devices', $dryRun ? 'Would delete' : 'Deleted', $count));
            $totalDeleted += $count;
        }

        if ($cleanAuditLogs) {
            $count = $this->cleanupAuditLogs($dryRun);
            $io->writeln(sprintf('%s %d old audit logs', $dryRun ? 'Would delete' : 'Deleted', $count));
            $totalDeleted += $count;
        }

        if ($dryRun) {
            $io->note('Dry run mode - no data was actually deleted');
        }

        $io->success(sprintf('Cleanup complete. Total records %s: %d', $dryRun ? 'that would be deleted' : 'deleted', $totalDeleted));

        return Command::SUCCESS;
    }

    private function cleanupEmailCodes(bool $dryRun): int
    {
        if ($dryRun) {
            return $this->entityManager->createQueryBuilder()
                ->select('COUNT(c.id)')
                ->from('App\Auth\Entity\TwoFactorEmailCode', 'c')
                ->where('c.expiresAt < :now')
                ->setParameter('now', new \DateTimeImmutable())
                ->getQuery()
                ->getSingleScalarResult();
        }

        return $this->emailCodeRepository->deleteExpired();
    }

    private function cleanupTrustedDevices(bool $dryRun): int
    {
        if ($dryRun) {
            return $this->entityManager->createQueryBuilder()
                ->select('COUNT(d.id)')
                ->from('App\Auth\Entity\UserTrustedDevice', 'd')
                ->where('d.expiresAt < :now')
                ->setParameter('now', new \DateTimeImmutable())
                ->getQuery()
                ->getSingleScalarResult();
        }

        return $this->trustedDeviceRepository->deleteExpired();
    }

    private function cleanupAuditLogs(bool $dryRun): int
    {
        $cutoff = (new \DateTimeImmutable())->modify('-90 days');

        if ($dryRun) {
            return $this->entityManager->createQueryBuilder()
                ->select('COUNT(l.id)')
                ->from('App\Auth\Entity\TwoFactorAuditLog', 'l')
                ->where('l.createdAt < :cutoff')
                ->setParameter('cutoff', $cutoff)
                ->getQuery()
                ->getSingleScalarResult();
        }

        return $this->entityManager->createQueryBuilder()
            ->delete('App\Auth\Entity\TwoFactorAuditLog', 'l')
            ->where('l.createdAt < :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->execute();
    }
}
