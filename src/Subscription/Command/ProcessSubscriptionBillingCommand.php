<?php

declare(strict_types=1);
namespace App\Subscription\Command;

use App\Subscription\Service\SubscriptionBillingService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ProcessSubscriptionBillingCommand extends Command
{
    public function __construct(
        private SubscriptionBillingService $billingService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('app:subscriptions:process-billing')
            ->setDescription('Process subscription billing and generate invoices');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('Starting subscription billing process...');

        try {
            $this->billingService->processSubscriptionBilling();
            $output->writeln('Subscription billing completed successfully.');
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $output->writeln('Error processing subscription billing: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
