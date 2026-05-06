<?php

declare(strict_types=1);

namespace App\Subscription\Controller;

use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\Subscription\Entity\SubscriptionDiscount;
use App\Subscription\Enum\SubscriptionTier;
use App\Subscription\Repository\SubscriptionDiscountRepository;
use App\Subscription\Service\SubscriptionService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * API controller for managing user subscriptions.
 * All endpoints require authentication; admin endpoints
 * additionally require ROLE_ADMIN.
 */
#[Route('/api/v1/user/subscription', name: 'api.user.subscription.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Subscriptions', description: 'Subscription management and billing')]
class UserSubscriptionController extends AbstractController
{
    use ApiResponseTrait;
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly SubscriptionService $subscriptionService, private readonly SubscriptionDiscountRepository $subscriptionDiscountRepository)
    {}

    #[Route('', name: 'get_subscription', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get current subscription',
        description: 'Returns the current active subscription for the authenticated user'
    )]
    #[OA\Response(
        response: 200,
        description: 'Current subscription details',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'id', type: 'integer'),
            new OA\Property(property: 'tier', type: 'string'),
            new OA\Property(property: 'status', type: 'string'),
            new OA\Property(property: 'amount', type: 'number'),
            new OA\Property(property: 'currency', type: 'string'),
            new OA\Property(property: 'startsAt', type: 'string', format: 'date-time'),
            new OA\Property(property: 'endsAt', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'nextBilledAt', type: 'string', format: 'date-time', nullable: true),
        ])
    )]
    #[OA\Response(response: 404, description: 'No active subscription found')]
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
    #[OA\Post(
        summary: 'Create a subscription',
        description: 'Creates a new subscription for the authenticated user'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['tier'],
            properties: [
                new OA\Property(property: 'tier', type: 'string', description: 'Subscription tier'),
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'Subscription created')]
    #[OA\Response(response: 400, description: 'Invalid subscription tier')]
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
    #[OA\Get(
        summary: 'Get billing history',
        description: 'Returns the billing history for the authenticated user'
    )]
    #[OA\Response(
        response: 200,
        description: 'Billing history',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'totalAmount', type: 'number'),
            new OA\Property(property: 'transactions', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'date', type: 'string', format: 'date-time'),
                new OA\Property(property: 'amount', type: 'number'),
                new OA\Property(property: 'originalAmount', type: 'number'),
                new OA\Property(property: 'description', type: 'string'),
            ])),
        ])
    )]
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
    #[OA\Post(
        summary: 'Cancel subscription',
        description: 'Cancels the current active subscription'
    )]
    #[OA\Response(response: 200, description: 'Subscription cancelled')]
    #[OA\Response(response: 404, description: 'No active subscription found')]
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
    #[OA\Post(
        summary: 'Renew subscription',
        description: 'Renews the current subscription'
    )]
    #[OA\Response(response: 200, description: 'Subscription renewed')]
    #[OA\Response(response: 404, description: 'No active subscription found')]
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
    #[OA\Post(
        summary: 'Check subscription status',
        description: 'Checks and updates the subscription status'
    )]
    #[OA\Response(response: 200, description: 'Subscription status checked')]
    #[OA\Response(response: 404, description: 'No active subscription found')]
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
    #[OA\Post(
        summary: 'Change subscription plan',
        description: 'Changes the current subscription to a different plan'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['plan'],
            properties: [
                new OA\Property(property: 'plan', type: 'string', description: 'New plan identifier'),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Plan changed')]
    #[OA\Response(response: 404, description: 'No active subscription found')]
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
    #[OA\Post(
        summary: 'Apply discount code',
        description: 'Applies a discount code to the current subscription'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['code'],
            properties: [
                new OA\Property(property: 'code', type: 'string', description: 'Discount code'),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Discount applied')]
    #[OA\Response(response: 404, description: 'No active subscription or discount not found')]
    #[OA\Response(response: 500, description: 'Error applying discount')]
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
    #[OA\Post(
        summary: 'Create discount code (Admin)',
        description: 'Creates a new discount code (requires admin role)'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['code', 'type', 'value'],
            properties: [
                new OA\Property(property: 'code', type: 'string'),
                new OA\Property(property: 'type', type: 'string', enum: ['percentage', 'fixed']),
                new OA\Property(property: 'value', type: 'number'),
                new OA\Property(property: 'valid_until', type: 'string', format: 'date-time'),
                new OA\Property(property: 'max_usages', type: 'integer'),
                new OA\Property(property: 'applicable_plans', type: 'array', items: new OA\Items(type: 'string')),
                new OA\Property(property: 'description', type: 'string'),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Discount created')]
    #[OA\Response(response: 400, description: 'Invalid discount data')]
    #[OA\Response(response: 500, description: 'Error creating discount')]
    public function createDiscount(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!$this->validateDiscountCodeData($data)) {
            return new JsonResponse(['message' => 'Invalid discount code data'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $discount = new SubscriptionDiscount();
            $value = (float) $data['value'];
            $validUntil = isset($data['valid_until']) ? new \DateTimeImmutable((string) $data['valid_until']) : new \DateTimeImmutable('+1 year');
            $discount->setCode($data['code']);
            $discount->setType($data['type']);
            $discount->setValidUntil($validUntil);
            $discount->setMaxUsages($data['max_usages'] ?? null);
            $discount->setApplicablePlans($data['applicable_plans'] ?? []);
            $discount->setDescription($data['description'] ?? null);
            $discount->setValue($value);
            $this->subscriptionService->createDiscount($this->getUser(), $discount);
        } catch (\Exception $e) {
            return new JsonResponse(['message' => 'Error creating discount code'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return new JsonResponse([
            'message' => 'Discount created',
            'discount' => [
                'id' => $discount->getId(),
                'code' => $discount->getCode(),
                'type' => $discount->getType(),
                'value' => $discount->getValue(),
                'valid_until' => $discount->getValidUntil()?->format('Y-m-d H:i:s'),
                'max_usages' => $discount->getMaxUsages(),
                'applicable_plans' => $discount->getApplicablePlans(),
                'description' => $discount->getDescription(),
            ],
        ], Response::HTTP_OK);
    }

    private function validateDiscountCodeData(array $data): bool
    {
        return isset($data['code']) && isset($data['type']) && isset($data['value']);
    }

    #[Route('/discounts', name: 'get_discounts', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    #[OA\Get(
        summary: 'List all discounts (Admin)',
        description: 'Returns all discount codes (requires admin role)'
    )]
    #[OA\Response(response: 200, description: 'List of discount codes')]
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

    #[Route('/discounts/detail', name: 'get_discount', methods: ['GET'])]
    #[OA\Get(
        description: 'Returns details of a specific discount code',
        summary: 'Get discount details'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['code'],
            properties: [
                new OA\Property(property: 'code', type: 'string'),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Discount details')]
    public function getDiscountDetails(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $discount = $this->subscriptionDiscountRepository->findOneBy(['code' => $data['code']]);
        if (!$discount) {
            return $this->errorResponse(code: ApiErrorCode::NOT_FOUND, message: 'Discount not found');
        }
        $subscriptionDiscount = $this->subscriptionService->getDiscountDetails($discount);

        return new JsonResponse($subscriptionDiscount, Response::HTTP_OK);
    }

}
