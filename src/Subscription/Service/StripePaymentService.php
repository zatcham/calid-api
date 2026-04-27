<?php

declare(strict_types=1);

namespace App\Subscription\Service;

use App\Subscription\Entity\Subscription;
use App\Subscription\Enum\SubscriptionStatus;
use App\Subscription\Enum\SubscriptionTier;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Subscription as StripeSubscription;
use Stripe\Webhook;

class StripePaymentService
{
    public function __construct(
        private readonly \Stripe\StripeClient $stripeClient,
        private readonly string $stripeWebhookSecret,
        private readonly string $appUrl,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Create a Stripe customer for a user.
     */
    public function createCustomer(User $user): string
    {
        try {
            $customer = $this->stripeClient->customers->create([
                'email' => $user->getEmail(),
                'name' => trim($user->getFirstName() . ' ' . $user->getLastName()),
                'metadata' => [
                    'user_id' => $user->getId(),
                ],
            ]);

            return $customer->id;
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to create Stripe customer', [
                'user_id' => $user->getId(),
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to create Stripe customer: ' . $e->getMessage());
        }
    }

    /**
     * Get or create a Stripe customer for a user.
     */
    public function getOrCreateCustomer(User $user): string
    {
        $metadata = $user->getUserSettings()?->getMetadata() ?? [];
        $stripeCustomerId = $metadata['stripe_customer_id'] ?? null;

        if ($stripeCustomerId) {
            try {
                $customer = $this->stripeClient->customers->retrieve($stripeCustomerId);
                if (!$customer->deleted) {
                    return $stripeCustomerId;
                }
            } catch (ApiErrorException $e) {
                $this->logger->warning('Failed to retrieve existing Stripe customer', [
                    'customer_id' => $stripeCustomerId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->createCustomer($user);
    }

    /**
     * Create a Stripe subscription for a user.
     */
    public function createSubscription(User $user, string $priceId): Subscription
    {
        try {
            $customerId = $this->getOrCreateCustomer($user);

            $stripeSubscription = $this->stripeClient->subscriptions->create([
                'customer' => $customerId,
                'items' => [
                    ['price' => $priceId],
                ],
                'metadata' => [
                    'user_id' => $user->getId(),
                ],
            ]);

            $subscription = new Subscription();
            $subscription->setUser($user);
            $subscription->setTier($this->getTierFromPriceId($priceId));
            $subscription->setAmount($stripeSubscription->items->data[0]->price->unit_amount / 100);
            $subscription->setCurrency(strtoupper($stripeSubscription->currency));
            $subscription->setStatus(SubscriptionStatus::ACTIVE);
            $subscription->setStartsAt(new \DateTimeImmutable('@' . $stripeSubscription->current_period_start));
            $subscription->setEndsAt(new \DateTimeImmutable('@' . $stripeSubscription->current_period_end));
            $subscription->setMetadata([
                'stripe_subscription_id' => $stripeSubscription->id,
                'stripe_customer_id' => $customerId,
                'stripe_price_id' => $priceId,
            ]);

            $this->entityManager->persist($subscription);
            $this->entityManager->flush();

            return $subscription;
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to create Stripe subscription', [
                'user_id' => $user->getId(),
                'price_id' => $priceId,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to create subscription: ' . $e->getMessage());
        }
    }

    /**
     * Cancel a Stripe subscription.
     */
    public function cancelSubscription(string $subscriptionId): void
    {
        try {
            $stripeSubscription = $this->stripeClient->subscriptions->retrieve($subscriptionId);
            $stripeSubscription->cancel();

            $this->logger->info('Stripe subscription cancelled', [
                'subscription_id' => $subscriptionId,
            ]);
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to cancel Stripe subscription', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to cancel subscription: ' . $e->getMessage());
        }
    }

    /**
     * Create a Stripe Checkout session for subscription.
     */
    public function createCheckoutSession(User $user, string $priceId): string
    {
        try {
            $customerId = $this->getOrCreateCustomer($user);

            $session = $this->stripeClient->checkout->sessions->create([
                'customer' => $customerId,
                'mode' => 'subscription',
                'line_items' => [
                    [
                        'price' => $priceId,
                        'quantity' => 1,
                    ],
                ],
                'success_url' => $this->appUrl . '/subscription/success?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $this->appUrl . '/subscription/cancel',
                'metadata' => [
                    'user_id' => $user->getId(),
                ],
                'subscription_data' => [
                    'metadata' => [
                        'user_id' => $user->getId(),
                    ],
                ],
            ]);

            return $session->url;
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to create Stripe checkout session', [
                'user_id' => $user->getId(),
                'price_id' => $priceId,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Failed to create checkout session: ' . $e->getMessage());
        }
    }

    /**
     * Handle Stripe webhook events.
     */
    public function handleWebhook(string $payload, string $signature): void
    {
        try {
            $event = Webhook::constructEvent(
                $payload,
                $signature,
                $this->stripeWebhookSecret
            );
        } catch (SignatureVerificationException $e) {
            $this->logger->error('Invalid Stripe webhook signature', [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Invalid webhook signature');
        }

        $this->logger->info('Processing Stripe webhook', [
            'event_type' => $event->type,
            'event_id' => $event->id,
        ]);

        match ($event->type) {
            'customer.subscription.created' => $this->handleSubscriptionCreated($event->data->object),
            'customer.subscription.updated' => $this->handleSubscriptionUpdated($event->data->object),
            'customer.subscription.deleted' => $this->handleSubscriptionDeleted($event->data->object),
            'invoice.paid' => $this->handleInvoicePaid($event->data->object),
            'invoice.payment_failed' => $this->handleInvoicePaymentFailed($event->data->object),
            default => $this->logger->info('Unhandled Stripe event type', ['type' => $event->type]),
        };
    }

    /**
     * Handle subscription created event.
     */
    private function handleSubscriptionCreated(StripeSubscription $stripeSubscription): void
    {
        $userId = $stripeSubscription->metadata->user_id ?? null;
        if (!$userId) {
            $this->logger->warning('Subscription created without user_id in metadata', [
                'subscription_id' => $stripeSubscription->id,
            ]);
            return;
        }

        $user = $this->entityManager->getRepository(User::class)->find($userId);
        if (!$user) {
            $this->logger->error('User not found for subscription', [
                'user_id' => $userId,
                'subscription_id' => $stripeSubscription->id,
            ]);
            return;
        }

        $existingSubscription = $this->findSubscriptionByStripeId($stripeSubscription->id);
        if ($existingSubscription) {
            return;
        }

        $priceId = $stripeSubscription->items->data[0]->price->id ?? null;
        $tier = $this->getTierFromPriceId($priceId);

        $subscription = new Subscription();
        $subscription->setUser($user);
        $subscription->setTier($tier);
        $subscription->setAmount($stripeSubscription->items->data[0]->price->unit_amount / 100);
        $subscription->setCurrency(strtoupper($stripeSubscription->currency));
        $subscription->setStatus($this->mapStripeStatus($stripeSubscription->status));
        $subscription->setStartsAt(new \DateTimeImmutable('@' . $stripeSubscription->current_period_start));
        $subscription->setEndsAt(new \DateTimeImmutable('@' . $stripeSubscription->current_period_end));
        $subscription->setMetadata([
            'stripe_subscription_id' => $stripeSubscription->id,
            'stripe_customer_id' => $stripeSubscription->customer,
            'stripe_price_id' => $priceId,
        ]);

        $this->entityManager->persist($subscription);

        if ($stripeSubscription->status === 'active') {
            $user->setHasActiveSubscription(true);
            $user->setPlan($tier->value);
        }

        $this->entityManager->flush();

        $this->logger->info('Subscription created from webhook', [
            'subscription_id' => $stripeSubscription->id,
            'user_id' => $userId,
        ]);
    }

    /**
     * Handle subscription updated event.
     */
    private function handleSubscriptionUpdated(StripeSubscription $stripeSubscription): void
    {
        $subscription = $this->findSubscriptionByStripeId($stripeSubscription->id);
        if (!$subscription) {
            $this->logger->warning('Subscription not found for update', [
                'stripe_subscription_id' => $stripeSubscription->id,
            ]);
            return;
        }

        $priceId = $stripeSubscription->items->data[0]->price->id ?? null;
        $subscription->setTier($this->getTierFromPriceId($priceId));
        $subscription->setAmount($stripeSubscription->items->data[0]->price->unit_amount / 100);
        $subscription->setStatus($this->mapStripeStatus($stripeSubscription->status));
        $subscription->setStartsAt(new \DateTimeImmutable('@' . $stripeSubscription->current_period_start));
        $subscription->setEndsAt(new \DateTimeImmutable('@' . $stripeSubscription->current_period_end));

        $user = $subscription->getUser();
        if ($user) {
            $isActive = in_array($stripeSubscription->status, ['active', 'trialing']);
            $user->setHasActiveSubscription($isActive);
            if ($isActive) {
                $user->setPlan($subscription->getTier()->value);
            }
        }

        $this->entityManager->flush();

        $this->logger->info('Subscription updated from webhook', [
            'subscription_id' => $stripeSubscription->id,
        ]);
    }

    /**
     * Handle subscription deleted event.
     */
    private function handleSubscriptionDeleted(StripeSubscription $stripeSubscription): void
    {
        $subscription = $this->findSubscriptionByStripeId($stripeSubscription->id);
        if (!$subscription) {
            $this->logger->warning('Subscription not found for deletion', [
                'stripe_subscription_id' => $stripeSubscription->id,
            ]);
            return;
        }

        $subscription->setStatus(SubscriptionStatus::CANCELLED);
        $subscription->setCancelledAt(new \DateTimeImmutable());

        $user = $subscription->getUser();
        if ($user) {
            $user->setHasActiveSubscription(false);
        }

        $this->entityManager->flush();

        $this->logger->info('Subscription deleted from webhook', [
            'subscription_id' => $stripeSubscription->id,
        ]);
    }

    /**
     * Handle invoice paid event.
     */
    private function handleInvoicePaid(object $invoice): void
    {
        $stripeSubscriptionId = $invoice->subscription ?? null;
        if (!$stripeSubscriptionId) {
            return;
        }

        $subscription = $this->findSubscriptionByStripeId($stripeSubscriptionId);
        if (!$subscription) {
            return;
        }

        $subscription->setLastBilledAt(new \DateTimeImmutable());
        $subscription->setStatus(SubscriptionStatus::ACTIVE);

        $user = $subscription->getUser();
        if ($user) {
            $user->setHasActiveSubscription(true);
        }

        $this->entityManager->flush();

        $this->logger->info('Invoice paid', [
            'invoice_id' => $invoice->id,
            'subscription_id' => $stripeSubscriptionId,
        ]);
    }

    /**
     * Handle invoice payment failed event.
     */
    private function handleInvoicePaymentFailed(object $invoice): void
    {
        $stripeSubscriptionId = $invoice->subscription ?? null;
        if (!$stripeSubscriptionId) {
            return;
        }

        $subscription = $this->findSubscriptionByStripeId($stripeSubscriptionId);
        if (!$subscription) {
            return;
        }

        $subscription->setStatus(SubscriptionStatus::PAST_DUE);

        $this->entityManager->flush();

        $this->logger->warning('Invoice payment failed', [
            'invoice_id' => $invoice->id,
            'subscription_id' => $stripeSubscriptionId,
        ]);
    }

    /**
     * Find subscription by Stripe subscription ID.
     */
    private function findSubscriptionByStripeId(string $stripeSubscriptionId): ?Subscription
    {
        $subscriptions = $this->entityManager->getRepository(Subscription::class)->findAll();
        foreach ($subscriptions as $subscription) {
            $metadata = $subscription->getMetadata();
            if (($metadata['stripe_subscription_id'] ?? null) === $stripeSubscriptionId) {
                return $subscription;
            }
        }
        return null;
    }

    /**
     * Map Stripe price ID to subscription tier.
     */
    private function getTierFromPriceId(?string $priceId): SubscriptionTier
    {
        // Map your Stripe price IDs to subscription tiers
        // These should be configured in your environment or database
        return match (true) {
            str_contains($priceId ?? '', 'basic') => SubscriptionTier::BASIC,
            str_contains($priceId ?? '', 'standard') => SubscriptionTier::STANDARD,
            str_contains($priceId ?? '', 'pro') => SubscriptionTier::PRO,
            str_contains($priceId ?? '', 'premium') => SubscriptionTier::PREMIUM,
            str_contains($priceId ?? '', 'enterprise') => SubscriptionTier::ENTERPRISE,
            default => SubscriptionTier::BASIC,
        };
    }

    /**
     * Map Stripe subscription status to internal status.
     */
    private function mapStripeStatus(string $stripeStatus): SubscriptionStatus
    {
        return match ($stripeStatus) {
            'active' => SubscriptionStatus::ACTIVE,
            'past_due' => SubscriptionStatus::PAST_DUE,
            'canceled' => SubscriptionStatus::CANCELLED,
            'unpaid' => SubscriptionStatus::SUSPENDED,
            'trialing' => SubscriptionStatus::TRIAL,
            'incomplete', 'incomplete_expired' => SubscriptionStatus::FAILED,
            default => SubscriptionStatus::PENDING,
        };
    }
}
