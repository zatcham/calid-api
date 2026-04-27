<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\Service\DataPruneService;
use App\User\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:data-prune', description: 'Prune data from InfluxDB based on user plans or data types')]
class DataPruneCommand extends Command
{

    private DataPruneService $pruneService;
    private UserRepository $userRepository;

    public function __construct(DataPruneService $pruneService, UserRepository $userRepository)
    {
        parent::__construct();

        $this->pruneService = $pruneService;
        $this->userRepository = $userRepository;
    }

    protected function configure()
    {
        $this
            ->setDescription('Prunes old data from InfluxDB based on retention policies or deletes user data (GDPR).')
            ->addOption('data-type', null, \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED, 'Prune only a specific data type')
            ->addOption('user', null, \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED, 'GDPR delete for a specific user id');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);


        $dataType = $input->getOption('data-type') ?: null;
        $userId = $input->getOption('user');

        if ($userId) {
            $user = $this->userRepository->find($userId);
            if (!$user) {
                $io->error(sprintf('User %s not found', $userId));
                return Command::FAILURE;
            }
            $this->pruneService->deleteUserData($user, $dataType);
            $io->success(sprintf('Deleted data for user %s', $userId));
            return Command::SUCCESS;
        }

        $this->pruneService->pruneData($dataType);

        $io->success('Data pruning completed successfully.');

        return Command::SUCCESS;
    }
}
