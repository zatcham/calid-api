<?php

declare(strict_types=1);

namespace App\Subscription\Controller;

use App\Subscription\Entity\SubscriptionDiscount;
use App\Subscription\Enum\SubscriptionTier;
use App\Subscription\Repository\SubscriptionDiscountRepository;
use App\Subscription\Service\SubscriptionService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/user/subscription', name: 'api.user.subscription.')]
class UserSubscriptionController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly SubscriptionService $subscriptionService, private readonly SubscriptionDiscountRepository $subscriptionDiscountRepository)
    {}

    #[Route('/', name: 'get_subscription', methods: ['GET'])]
    public function getCurrentSubscription(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $subscription = $this->subscriptionService->getCurrentSubscription($user);

        if (!$subscription) {
            return new JsonResponse(['message' => 'No active subscription found'], 404);
        }
        $output = [
            'id' => $subscription->getId(),
            'tier' => $subscription->getTier(),
            'status' => $subscription->getStatus(),
            'amount' => $subscription->getAmount(),
            'currency' => $subscription->getCurrency(),
            'startsAt' => $subscription->getStartsAt()?->format('Y-m-d H:i:s'),
            'endsAt' => $subscription->getEndsAt()?->format('Y-m-d H:i:s'),
            'cancelledAt' => $subscription->getCancelledAt()?->format('Y-m-d H:i:s'),
            'nextBilledAt' => $subscription->getNextBilledAt()?->format('Y-m-d H:i:s'),
            'lastBilledAt' => $subscription->getLastBilledAt()?->format('Y-m-d H:i:s'),
            'metadata' => $subscription->getMetadata(),
        ];

        return new JsonResponse($output, Response::HTTP_OK);
    }

    public function getAllCurrentSubscriptions(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $subscriptions = $this->subscriptionService->getAllCurrentSubscriptions($user);

        if (!$subscriptions) {
            return new JsonResponse(['message' => 'No active subscriptions found'], 404);
        }

        $output = [];
        foreach ($subscriptions as $subscription) {
            $output[] = [
                'id' => $subscription->getId(),
                'tier' => $subscription->getTier(),
                'status' => $subscription->getStatus(),
                'amount' => $subscription->getAmount(),
                'currency' => $subscription->getCurrency(),
                'startsAt' => $subscription->getStartsAt()?->format('Y-m-d H:i:s'),
                'endsAt' => $subscription->getEndsAt()?->format('Y-m-d H:i:s'),
                'cancelledAt' => $subscription->getCancelledAt()?->format('Y-m-d H:i:s'),
                'nextBilledAt' => $subscription->getNextBilledAt()?->format('Y-m-d H:i:s'),
                'lastBilledAt' => $subscription->getLastBilledAt()?->format('Y-m-d H:i:s'),
                'metadata' => $subscription->getMetadata(),
            ];
        }

        return new JsonResponse($output, Response::HTTP_OK);
    }

    #[Route('/create', name: 'create_subscription', methods: ['POST'])]
    public function createSubscription(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true);
        $tier = SubscriptionTier::tryFrom($data['tier']);
        if (!$tier) {
            return new JsonResponse(['message' => 'Invalid subscription tier'], 400);
        }

        $subscription = $this->subscriptionService->createSubscription($user, $tier);

        return $this->json($subscription, 201, [], ['groups' => 'subscription']);
    }

    #[Route('/billing-history', name: 'billing_history', methods: ['GET'])]
    public function getBillingHistory(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $billingHistory = $this->subscriptionService->getBillingHistory($user);

        $response = [
            'totalAmount' => 0,
            'transactions' => [],
        ];

        foreach ($billingHistory as $transaction) {
            $amount = $transaction->getAmount();
            if ($transaction->getDiscount()) {
                $amount = $this->applyDiscount($amount, $transaction->getDiscount());
            }

            $response['totalAmount'] += $amount;
            $response['transactions'][] = [
                'id' => $transaction->getId(),
                'date' => $transaction->getCreatedAt()->format('Y-m-d H:i:s'),
                'amount' => $amount,
                'originalAmount' => $transaction->getAmount(),
                'discount' => $transaction->getDiscount()?->toArray(),
                'description' => $transaction->getDescription(),
            ];
        }

        return $this->json($response);
    }

    private function applyDiscount(float $amount, array $discount): float
    {
        $discountType = $discount['type'];
        $discountValue = $discount['value'];

        if ($discountType === 'percentage') {
            return $amount - ($amount * $discountValue / 100);
        }

        if ($discountType === 'fixed') {
            return $amount - $discountValue;
        }

        return $amount;
    }

    #[Route('/cancel', name: 'cancel_subscription', methods: ['POST'])]
    public function cancelSubscription(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $subscription = $this->subscriptionService->getCurrentSubscription($user);

        if (!$subscription) {
            return new JsonResponse(['message' => 'No active subscription found'], 404);
        }

        $this->subscriptionService->cancelSubscription($subscription);

        return new JsonResponse(['message' => 'Subscription cancelled'], 200);
    }

    #[Route('/renew', name: 'renew_subscription', methods: ['POST'])]
    public function renewSubscription(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $subscription = $this->subscriptionService->getCurrentSubscription($user);

        if (!$subscription) {
            return new JsonResponse(['message' => 'No active subscription found'], 404);
        }

        $this->subscriptionService->renewSubscription($subscription);

        return new JsonResponse(['message' => 'Subscription renewed'], 200);
    }

    #[Route('/check-status', name: 'check_subscription_status', methods: ['POST'])]
    public function checkSubscriptionStatus(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $subscription = $this->subscriptionService->getCurrentSubscription($user);

        if (!$subscription) {
            return new JsonResponse(['message' => 'No active subscription found'], 404);
        }

        $this->subscriptionService->checkSubscriptionStatus($subscription);

        return new JsonResponse(['message' => 'Subscription status checked'], 200);
    }

    #[Route('/change-plan', name: 'change_plan', methods: ['POST'])]
    public function changePlan(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $subscription = $this->subscriptionService->getCurrentSubscription($user);

        if (!$subscription) {
            return new JsonResponse(['message' => 'No active subscription found'], 404);
        }

        $data = json_decode($request->getContent(), true);
        $newPlan = $data['plan'];

        $this->subscriptionService->changePlan($subscription, $newPlan);

        return new JsonResponse(['message' => 'Subscription plan changed'], 200);
    }

    #[Route('/discounts', name: 'add_discount', methods: ['POST'])]
    public function addDiscount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $subscription = $this->subscriptionService->getCurrentSubscription($user);

        if (!$subscription) {
            return new JsonResponse(['message' => 'No active subscription found'], 404);
        }

        $data = json_decode($request->getContent(), true);
        $discount = $this->subscriptionDiscountRepository->findOneBy(['code' => $data['code']]);
        if (!$discount) {
            return new JsonResponse(['message' => 'Discount code not found'], 404);
        }

        try {
            $this->subscriptionService->addDiscount($subscription, $discount);
        } catch (\Exception $e) {
            return new JsonResponse(['message' => 'Error adding discount code', 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse(['message' => 'Discount added'], 200);
    }


    #[Route('/discounts/create', name: 'create_discount', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function createDiscount(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!$this->validateDiscountCodeData($data)) {
            return new JsonResponse(['message' => 'Invalid discount code data'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $discount = new SubscriptionDiscount();
            $value = (float) $data['value'];
            $discount->setCode($data['code']);
            $discount->setType($data['type']);
            $discount->setValidUntil($data['valid_until'] ?? new \DateTimeImmutable('+1 year'));
            $discount->setMaxUsages($data['max_usages'] ?? null);
            $discount->setApplicablePlans($data['applicable_plans'] ?? []);
            $discount->setDescription($data['description'] ?? null);
            $discount->setValue($value);
            $this->subscriptionService->createDiscount($this->getUser(), $discount);
        } catch (\Exception $e) {
            return new JsonResponse(['message' => 'Error creating discount code'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return new JsonResponse(['message' => 'Discount created'], Response::HTTP_OK); // TODO : Return object
    }

    private function validateDiscountCodeData(array $data): bool
    {
        return isset($data['code']) && isset($data['type']) && isset($data['value']);
    }

    #[Route('/discounts', name: 'get_discounts', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function getAllDiscounts(): JsonResponse
    {
        $discounts = $this->subscriptionService->getAllDiscounts();

        $output = [];
        foreach ($discounts as $discount) {
            $output[] = [
                'id' => $discount->getId(),
                'code' => $discount->getCode(),
                'type' => $discount->getType(),
                'description' => $discount->getDescription(),
                'valid_from' => $discount->getValidFrom()?->format('Y-m-d H:i:s'),
                'valid_until' => $discount->getValidUntil()?->format('Y-m-d H:i:s'),
                'max_usages' => $discount->getMaxUsages(),
                'applicable_plans' => $discount->getApplicablePlans(),
                'duration_months' => $discount->getDurationMonths(),
                'is_active' => $discount->isActive(),
                'created_at' => $discount->getCreatedAt()?->format('Y-m-d H:i:s'),
                'updated_at' => $discount->getUpdatedAt()?->format('Y-m-d H:i:s'),
                'value' => $discount->getValue(),
            ];
        }

        return new JsonResponse($output, Response::HTTP_OK);
    }

    #[Route('/discounts/detail/', name: 'get_discount', methods: ['GET'])]
    public function getDiscountDetails(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $discount = $this->subscriptionDiscountRepository->findOneBy(['code' => $data['code']]);
        $subscriptionDiscount = $this->subscriptionService->getDiscountDetails($discount);

        return new JsonResponse($subscriptionDiscount, Response::HTTP_OK);
    }

}
