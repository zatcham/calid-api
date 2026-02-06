<?php

namespace App\Subscription\Service;

use App\Subscription\Entity\Subscription;
use App\Subscription\Entity\SubscriptionDiscount;
use App\Subscription\Entity\SubscriptionDiscountUsage;
use App\Subscription\Enum\SubscriptionStatus;
use App\Subscription\Enum\SubscriptionTier;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service for subscription operations.
 *
 */

class SubscriptionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ?StripePaymentService $stripePaymentService = null,
    ) {
    }

    public function createSubscription(User $user, SubscriptionTier $tier, \DateTimeImmutable $startsAt = null) : Subscription
    {
        $subscription = new Subscription();
        $subscription->setUser($user);
        $subscription->setTier($tier);
        $subscription->setAmount($tier->getPrice());
        $subscription->setCurrency('GBP');
        $subscription->setStartsAt($startsAt ?? new \DateTimeImmutable());
        $subscription->setEndsAt($subscription->getStartsAt()->modify('+1 month'));

        $this->entityManager->persist($subscription);
        $this->entityManager->flush();

        return $subscription;
    }

    public function cancelSubscription(Subscription $subscription): void
    {
        $subscription->setStatus(SubscriptionStatus::CANCELLED);
        $subscription->setCancelledAt(new \DateTimeImmutable());

        $this->entityManager->flush();
    }

    public function renewSubscription(Subscription $subscription): void
    {
        if ($subscription->getStatus() !== SubscriptionStatus::ACTIVE) {
            throw new \LogicException('Cannot renew a subscription that is not active.');
//            return;
        }

        $subscription->setStatus(SubscriptionStatus::ACTIVE);
        $subscription->setEndsAt($subscription->getEndsAt()->modify('+1 month'));

        // Create new, then activate

        $this->entityManager->flush();
    }

    public function activateSubscription(Subscription $subscription) : void
    {
        // Verify payment with Stripe if available
        $metadata = $subscription->getMetadata();
        $stripeSubscriptionId = $metadata['stripe_subscription_id'] ?? null;

        if ($stripeSubscriptionId && $this->stripePaymentService) {
            // Subscription is managed by Stripe, status will be updated via webhooks
            $subscription->setStatus(SubscriptionStatus::ACTIVE);
            $user = $subscription->getUser();
            $user->setPlan($subscription->getTier()->value);
            $user->setHasActiveSubscription(true);
        } elseif ($subscription->getAmount() <= 0) {
            // Free subscription or fully discounted - activate immediately
            $subscription->setStatus(SubscriptionStatus::ACTIVE);
            $user = $subscription->getUser();
            $user->setPlan($subscription->getTier()->value);
            $user->setHasActiveSubscription(true);
        } else {
            // Payment required but no Stripe subscription - keep pending
            $subscription->setStatus(SubscriptionStatus::PENDING);
        }

        // Flush em
        $this->entityManager->flush();
    }

    public function checkSubscriptionStatus(Subscription $subscription): void
    {
        if ($subscription->getStatus() !== SubscriptionStatus::ACTIVE) {
            return;
        }

        if ($subscription->getEndsAt() < new \DateTimeImmutable()) {
            $subscription->setStatus(SubscriptionStatus::EXPIRED);
            if ($subscription->getUser()) {
                $subscription->getUser()->setHasActiveSubscription(false);
            }
        }

        $this->entityManager->flush();
    }

    public function getCurrentSubscription(User $user): ?Subscription
    {
        return $this->entityManager->getRepository(Subscription::class)->findOneBy([
            'user' => $user,
            'status' => SubscriptionStatus::ACTIVE
        ]);
    }

    public function addDiscount(Subscription $subscription, SubscriptionDiscount $discount): void
    {
        // Check if discount is valid
        if ($discount->getValidFrom() > new \DateTimeImmutable()) {
            throw new \LogicException('Discount is not valid yet.');
        }
        // Check if discount is expired (if null, no expiry)
        if ($discount->getValidUntil() && $discount->getValidUntil() < new \DateTimeImmutable()) {
            throw new \LogicException('Discount has expired.');
        }
        // Check if discount has been used
        if ($discount->getUsages()->count() >= $discount->getMaxUsages()) {
            throw new \LogicException('Discount has been used too many times.');
        }
        // Get discount type
        $type = $discount->getType();
        $plans = $discount->getApplicablePlans();
        if (!in_array($subscription->getTier(), $plans, true) && $plans) {
            throw new \LogicException('Discount is not applicable to this plan.');
        }
        // Percentage = money off
        if ($type === 'percentage') {
            $subscription->setAmount($subscription->getAmount() - ($subscription->getAmount() * $discount->getValue() / 100));
        }
        // Fixed = money off
        if ($type === 'fixed') {
            $subscription->setAmount($subscription->getAmount() - $discount->getValue());
        }
        if ($type === 'credit') {
            $subscription->setAmount($subscription->getAmount() - $discount->getValue());
        }
        if ($type === 'free_months') {
            // Is a better plan available?
            if ($discount->getValue() > $subscription->getAmount()) {
                $subscription->setTier($discount->getApplicablePlans()[0]);
                $subscription->setAmount($discount->getValue());
            }
            if (!$subscription->getEndsAt() || $subscription->getEndsAt() < new \DateTimeImmutable()) {
                $subscription->setEndsAt(new \DateTimeImmutable());
            }
            $subscription->setEndsAt($subscription->getEndsAt()->modify('+' . $discount->getValue() . ' months'));
        }

        // If discount is greater than subscription amount (or equal to free months), auto start subscription
        if ($discount->getValue() >= $subscription->getAmount()) {
            $subscription->setStartsAt(new \DateTimeImmutable());
        }

        $discountUsage = new SubscriptionDiscountUsage();
        $discountUsage->setDiscount($discount);
        $discountUsage->setSubscription($subscription);
        $discountUsage->setUsedAt(new \DateTimeImmutable());
        $discountUsage->setAppliedRules([
            'type' => $type,
            'value' => $discount->getValue(),
            'plans' => $plans,
        ]);
        $discountUsage->setIpAddress($_SERVER['REMOTE_ADDR']);
        $discountUsage->setUserAgent($_SERVER['HTTP_USER_AGENT']);
        $discountUsage->setUser($subscription->getUser());
        $discountUsage->setDiscountAmount($discount->getValue());
        $discountUsage->setOriginalAmount($subscription->getAmount());

        $this->entityManager->persist($discountUsage);

        // Is subscription ready to be activated?
        if ($subscription->getAmount() <= 0) {
            $this->activateSubscription($subscription);
        }

        $discount->getUsages()->add($discountUsage);
        $this->entityManager->flush();
    }

    public function createDiscount(User $user, SubscriptionDiscount $discount): void
    {
        $discount->setCreatedBy($user);
        $this->entityManager->persist($discount);
        $this->entityManager->flush();
    }

    public function getDiscountDetails(SubscriptionDiscount $discount): array
    {
        return [
            'type' => $discount->getType(),
            'value' => $discount->getValue(),
            'description' => $discount->getDescription(),
            'valid_from' => $discount->getValidFrom(),
            'valid_until' => $discount->getValidUntil(),
            'max_usages' => $discount->getMaxUsages(),
            'applicable_plans' => $discount->getApplicablePlans(),
            'duration_months' => $discount->getDurationMonths(),
            'is_active' => $discount->isActive(),
            'created_at' => $discount->getCreatedAt(),
            'updated_at' => $discount->getUpdatedAt(),
            'created_by' => $discount->getCreatedBy(),
            'usages' => $discount->getUsages(),
        ];
    }

    public function getAllDiscounts(): array
    {
        return $this->entityManager->getRepository(SubscriptionDiscount::class)->findAll();
    }

    public function getSubscriptionStatus(Subscription $subscription): string
    {
        return match($subscription->getStatus()) {
            'pending' => 'Pending',
            'active' => 'Active',
            'cancelled' => 'Cancelled',
            'expired' => 'Expired',
            'suspended' => 'Suspended',
            'failed' => 'Failed',
            'trial' => 'Trial',
            'past_due' => 'Past Due',
            default => 'Unknown'
        };
    }

    public function getSubscriptionTier(Subscription $subscription): string
    {
        return match($subscription->getTier()) {
            'basic' => 'Basic',
            'standard' => 'Standard',
            'pro' => 'Pro',
            'premium' => 'Premium',
            'enterprise' => 'Enterprise',
            default => 'Unknown'
        };
    }

    public function getSubscriptionFeatures(Subscription $subscription): array
    {
        return SubscriptionTier::from($subscription->getTier())->getFeatures();
    }

    /**
     * Create a checkout session for Stripe payment.
     */
    public function createStripeCheckoutSession(User $user, string $priceId): string
    {
        if (!$this->stripePaymentService) {
            throw new \LogicException('Stripe payment service is not configured.');
        }

        return $this->stripePaymentService->createCheckoutSession($user, $priceId);
    }

    /**
     * Cancel subscription via Stripe.
     */
    public function cancelStripeSubscription(Subscription $subscription): void
    {
        if (!$this->stripePaymentService) {
            throw new \LogicException('Stripe payment service is not configured.');
        }

        $metadata = $subscription->getMetadata();
        $stripeSubscriptionId = $metadata['stripe_subscription_id'] ?? null;

        if (!$stripeSubscriptionId) {
            throw new \LogicException('Subscription does not have a Stripe subscription ID.');
        }

        $this->stripePaymentService->cancelSubscription($stripeSubscriptionId);
        $this->cancelSubscription($subscription);
    }
}