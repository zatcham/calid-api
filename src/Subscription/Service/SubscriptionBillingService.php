<?php

declare(strict_types=1);
namespace App\Subscription\Service;

use App\Subscription\Entity\Subscription;
use App\Subscription\Entity\SubscriptionInvoice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

class SubscriptionBillingService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubscriptionInvoiceService $invoiceService,
        private LockFactory $lockFactory,
    ) {}

    public function processSubscriptionBilling(): void
    {
        $lock = $this->lockFactory->createLock('subscription_billing');

        if (!$lock->acquire()) {
            return; // Another process is already running
        }

        try {
            $this->processPendingBillings();
        } finally {
            $lock->release();
        }
    }

    private function processPendingBillings(): void
    {
        $subscriptions = $this->entityManager->getRepository(Subscription::class)
            ->findPendingBillings();

        foreach ($subscriptions as $subscription) {
            $this->processSubscription($subscription);
        }
    }

    private function processSubscription(Subscription $subscription): void
    {
        // Skip if already billed for current period
        if ($this->hasCurrentPeriodInvoice($subscription)) {
            return;
        }

        // Create invoice based on subscription type
        if ($subscription->getOrganisation()) {
            $this->createOrganizationInvoice($subscription);
        } else {
            $this->createUserInvoice($subscription);
        }

        // Update next billing date
        $subscription->setLastBilledAt(new \DateTimeImmutable());
        $this->entityManager->persist($subscription);
        $this->entityManager->flush();
    }

    private function hasCurrentPeriodInvoice(Subscription $subscription): bool
    {
        $startOfPeriod = new \DateTimeImmutable('first day of this month midnight');

        $invoice = $this->entityManager->getRepository(SubscriptionInvoice::class)
            ->findOneBy([
                'subscription' => $subscription,
                'createdAt' => ['>=', $startOfPeriod]
            ]);

        return $invoice !== null;
    }

    private function createOrganizationInvoice(Subscription $subscription): void
    {
        $organization = $subscription->getOrganisation();
        $this->invoiceService->createInvoiceFromSubscription($subscription, null, $organization);
    }

    private function createUserInvoice(Subscription $subscription): void
    {
        $user = $subscription->getUser();
        $this->invoiceService->createInvoiceFromSubscription($subscription, $user);
    }
}