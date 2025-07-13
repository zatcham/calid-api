<?php

declare(strict_types=1);

namespace App\Subscription\Command;

use App\Subscription\Repository\SubscriptionRepository;
use App\Subscription\Service\SubscriptionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:subscriptions:process-renewal', description: 'Process subscription renewals')]
class ProcessSubscriptionRenewalCommand extends Command
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly SubscriptionService $subscriptionService
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $subscriptions = $this->subscriptionRepository->findActiveSubscriptionsToRenew();

        foreach ($subscriptions as $subscription) {
            $this->subscriptionService->renewSubscription($subscription);
        }

        return Command::SUCCESS;
    }
}
