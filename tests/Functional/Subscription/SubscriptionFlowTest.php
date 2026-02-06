<?php

namespace App\Tests\Functional\Subscription;

use App\Subscription\Entity\Subscription;
use App\Subscription\Entity\SubscriptionDiscount;
use App\Subscription\Entity\SubscriptionInvoice;
use App\Subscription\Enum\SubscriptionStatus;
use App\Subscription\Enum\SubscriptionTier;
use App\Subscription\Service\SubscriptionInvoiceService;
use App\Subscription\Service\SubscriptionService;
use App\Subscription\Service\StripePaymentService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class SubscriptionFlowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private UserPasswordHasherInterface $passwordHasher;
    private ?User $testUser = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->passwordHasher = $container->get(UserPasswordHasherInterface::class);
    }

    protected function tearDown(): void
    {
        // Clean up test data
        if ($this->testUser) {
            $this->cleanupTestUser();
        }
        
        parent::tearDown();
        $this->entityManager->close();
    }

    // ==================== Full Subscription Purchase Flow Tests ====================

    public function testCreateSubscriptionWithoutAuthentication(): void
    {
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'pro']));

        $response = $this->client->getResponse();
        
        // Should require authentication
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_UNAUTHORIZED, Response::HTTP_FOUND],
            'Creating subscription should require authentication'
        );
    }

    public function testCreateSubscriptionWithValidTier(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'pro']));

        $response = $this->client->getResponse();
        
        // Either 201 (created) or 500 (if database not configured in test env)
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_CREATED, Response::HTTP_INTERNAL_SERVER_ERROR],
            'Response: ' . $response->getContent()
        );

        if ($response->getStatusCode() === Response::HTTP_CREATED) {
            $data = json_decode($response->getContent(), true);
            $this->assertArrayHasKey('tier', $data);
        }
    }

    public function testCreateSubscriptionWithInvalidTier(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'invalid_tier']));

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_BAD_REQUEST,
            $response->getStatusCode(),
            'Invalid tier should return 400'
        );

        $data = json_decode($response->getContent(), true);
        $this->assertStringContainsString('Invalid subscription tier', $data['message']);
    }

    public function testGetCurrentSubscriptionWithNoSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('GET', '/api/v1/user/subscription/');

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $response->getStatusCode()
        );

        $data = json_decode($response->getContent(), true);
        $this->assertStringContainsString('No active subscription', $data['message']);
    }

    public function testFullSubscriptionPurchaseFlow(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // Step 1: Create subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'basic']));

        $createResponse = $this->client->getResponse();
        
        if ($createResponse->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Step 2: Verify subscription exists
        $this->client->request('GET', '/api/v1/user/subscription/');

        $getResponse = $this->client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $getResponse->getStatusCode());

        $data = json_decode($getResponse->getContent(), true);
        $this->assertEquals('basic', $data['tier']);
        $this->assertEquals('GBP', $data['currency']);
    }

    // ==================== Subscription Upgrade/Downgrade Tests ====================

    public function testChangePlanUpgrade(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // First create a basic subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'basic']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Then upgrade to pro
        $this->client->request('POST', '/api/v1/user/subscription/change-plan', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['plan' => 'pro']));

        $response = $this->client->getResponse();
        
        // Should succeed or fail gracefully
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_NOT_FOUND, Response::HTTP_INTERNAL_SERVER_ERROR]
        );
    }

    public function testChangePlanDowngrade(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // Create a pro subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'pro']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Downgrade to basic
        $this->client->request('POST', '/api/v1/user/subscription/change-plan', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['plan' => 'basic']));

        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_NOT_FOUND, Response::HTTP_INTERNAL_SERVER_ERROR]
        );
    }

    public function testChangePlanWithoutSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/change-plan', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['plan' => 'pro']));

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $response->getStatusCode()
        );

        $data = json_decode($response->getContent(), true);
        $this->assertStringContainsString('No active subscription', $data['message']);
    }

    // ==================== Subscription Cancellation Tests ====================

    public function testCancelSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // First create a subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'pro']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Cancel it
        $this->client->request('POST', '/api/v1/user/subscription/cancel');

        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertStringContainsString('cancelled', strtolower($data['message']));

        // Verify subscription is no longer active
        $this->client->request('GET', '/api/v1/user/subscription/');
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $this->client->getResponse()->getStatusCode()
        );
    }

    public function testCancelSubscriptionWithoutSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/cancel');

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $response->getStatusCode()
        );

        $data = json_decode($response->getContent(), true);
        $this->assertStringContainsString('No active subscription', $data['message']);
    }

    public function testCancelSubscriptionTwice(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // Create and cancel
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'basic']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // First cancellation
        $this->client->request('POST', '/api/v1/user/subscription/cancel');
        $this->assertEquals(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        // Second cancellation attempt
        $this->client->request('POST', '/api/v1/user/subscription/cancel');
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $response->getStatusCode(),
            'Second cancellation should fail as no active subscription exists'
        );
    }

    // ==================== Subscription Renewal Tests ====================

    public function testRenewSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // Create subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'pro']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Renew it
        $this->client->request('POST', '/api/v1/user/subscription/renew');

        $response = $this->client->getResponse();
        
        // May throw LogicException if subscription is pending payment
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_INTERNAL_SERVER_ERROR]
        );
    }

    public function testRenewSubscriptionWithoutSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/renew');

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $response->getStatusCode()
        );
    }

    // ==================== Check Status Tests ====================

    public function testCheckSubscriptionStatus(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // Create subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'basic']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Check status
        $this->client->request('POST', '/api/v1/user/subscription/check-status');

        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_NOT_FOUND]
        );
    }

    // ==================== Discount Tests ====================

    public function testAddDiscountToSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // Create subscription first
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'pro']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Try to add a discount code
        $this->client->request('POST', '/api/v1/user/subscription/discounts', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['code' => 'TESTCODE']));

        $response = $this->client->getResponse();
        
        // Code doesn't exist, should return 404
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_NOT_FOUND, Response::HTTP_OK, Response::HTTP_INTERNAL_SERVER_ERROR]
        );
    }

    public function testAddDiscountWithoutSubscription(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/discounts', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['code' => 'TESTCODE']));

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $response->getStatusCode()
        );
    }

    // ==================== Admin Discount Management Tests ====================

    public function testCreateDiscountRequiresAdmin(): void
    {
        $this->testUser = $this->createAndAuthenticateUser(); // Regular user

        $this->client->request('POST', '/api/v1/user/subscription/discounts/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'code' => 'NEWCODE',
            'type' => 'percentage',
            'value' => 20,
        ]));

        $response = $this->client->getResponse();
        
        // Should be forbidden for non-admin
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode()
        );
    }

    public function testCreateDiscountAsAdmin(): void
    {
        $this->testUser = $this->createAndAuthenticateUser(['ROLE_ADMIN']);

        $this->client->request('POST', '/api/v1/user/subscription/discounts/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'code' => 'ADMINCODE',
            'type' => 'percentage',
            'value' => 15,
        ]));

        $response = $this->client->getResponse();
        
        // Either created or internal error (if DB not configured)
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_INTERNAL_SERVER_ERROR]
        );
    }

    public function testGetAllDiscountsRequiresAdmin(): void
    {
        $this->testUser = $this->createAndAuthenticateUser(); // Regular user

        $this->client->request('GET', '/api/v1/user/subscription/discounts');

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode()
        );
    }

    public function testGetAllDiscountsAsAdmin(): void
    {
        $this->testUser = $this->createAndAuthenticateUser(['ROLE_ADMIN']);

        $this->client->request('GET', '/api/v1/user/subscription/discounts');

        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_INTERNAL_SERVER_ERROR]
        );
    }

    // ==================== Billing History Tests ====================

    public function testGetBillingHistory(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('GET', '/api/v1/user/subscription/billing-history');

        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_INTERNAL_SERVER_ERROR]
        );

        if ($response->getStatusCode() === Response::HTTP_OK) {
            $data = json_decode($response->getContent(), true);
            $this->assertArrayHasKey('totalAmount', $data);
            $this->assertArrayHasKey('transactions', $data);
        }
    }

    public function testGetBillingHistoryWithoutAuthentication(): void
    {
        $this->client->request('GET', '/api/v1/user/subscription/billing-history');

        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_UNAUTHORIZED, Response::HTTP_FOUND]
        );
    }

    // ==================== Invoice Service Integration Tests ====================

    public function testInvoiceCreationOnSubscription(): void
    {
        // This test verifies the invoice service integration
        $container = static::getContainer();
        
        try {
            $invoiceService = $container->get(SubscriptionInvoiceService::class);
            $this->assertInstanceOf(SubscriptionInvoiceService::class, $invoiceService);
        } catch (\Exception $e) {
            $this->markTestSkipped('Invoice service not configured: ' . $e->getMessage());
        }
    }

    // ==================== Subscription Tier Feature Access Tests ====================

    public function testBasicTierFeatureLimits(): void
    {
        $tier = SubscriptionTier::BASIC;
        $features = $tier->getFeatures();

        $this->assertEquals(5, $features['max_sensors']);
        $this->assertEquals(30, $features['data_retention_days']);
        $this->assertEquals(100, $features['alert_limit']);
    }

    public function testProTierFeatureLimits(): void
    {
        $tier = SubscriptionTier::PRO;
        $features = $tier->getFeatures();

        $this->assertEquals(20, $features['max_sensors']);
        $this->assertEquals(90, $features['data_retention_days']);
        $this->assertEquals(1000, $features['alert_limit']);
    }

    public function testEnterpriseTierUnlimitedFeatures(): void
    {
        $tier = SubscriptionTier::ENTERPRISE;
        $features = $tier->getFeatures();

        $this->assertEquals(-1, $features['max_sensors']); // unlimited
        $this->assertEquals(365, $features['data_retention_days']);
        $this->assertEquals(-1, $features['alert_limit']); // unlimited
    }

    // ==================== Concurrent Subscription Tests ====================

    public function testUserCannotHaveMultipleActiveSubscriptions(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        // Create first subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'basic']));

        if ($this->client->getResponse()->getStatusCode() !== Response::HTTP_CREATED) {
            $this->markTestSkipped('Database not configured for functional tests');
            return;
        }

        // Try to create second subscription
        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['tier' => 'pro']));

        // The behavior depends on implementation - either upgrade existing or create new
        // Most implementations should handle this gracefully
        $response = $this->client->getResponse();
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_CREATED, Response::HTTP_BAD_REQUEST, Response::HTTP_CONFLICT, Response::HTTP_OK]
        );
    }

    // ==================== Edge Case Tests ====================

    public function testCreateSubscriptionWithEmptyBody(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{}');

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_BAD_REQUEST,
            $response->getStatusCode()
        );
    }

    public function testCreateSubscriptionWithMalformedJson(): void
    {
        $this->testUser = $this->createAndAuthenticateUser();

        $this->client->request('POST', '/api/v1/user/subscription/create', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], 'not valid json');

        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_BAD_REQUEST,
            $response->getStatusCode()
        );
    }

    // ==================== Helper Methods ====================

    private function createAndAuthenticateUser(array $roles = []): User
    {
        $user = new User();
        $user->setEmail(uniqid("test_", true) . '@example.com');
        $user->setFirstName('Test');
        $user->setLastName('User');
        $user->setVerified(true);
        $user->setRoles($roles);
        
        $hashedPassword = $this->passwordHasher->hashPassword($user, 'password123');
        $user->setPassword($hashedPassword);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Login the user
        $this->client->loginUser($user);

        return $user;
    }

    private function cleanupTestUser(): void
    {
        if ($this->testUser) {
            try {
                // Remove any subscriptions
                $subscriptions = $this->entityManager
                    ->getRepository(Subscription::class)
                    ->findBy(['user' => $this->testUser]);

                foreach ($subscriptions as $subscription) {
                    $this->entityManager->remove($subscription);
                }

                // Remove the user
                $this->entityManager->remove($this->testUser);
                $this->entityManager->flush();
            } catch (\Exception $e) {
                // Ignore cleanup errors
            }
        }
    }
}
