<?php

namespace App\Tests\Unit\Subscription;

use App\Subscription\Entity\Subscription;
use App\Subscription\Service\StripePaymentService;
use App\User\Entity\User;
use App\User\Entity\UserSettings;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Stripe\Service\Checkout\SessionService;
use Stripe\Service\CustomerService;
use Stripe\Service\SubscriptionService;
use Stripe\StripeClient;
use Stripe\Checkout\Session;
use Stripe\Customer;
use Stripe\Subscription as StripeSubscription;

class StripePaymentServiceTest extends TestCase
{
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&LoggerInterface $logger;
    private MockObject&StripeClient $stripeClient;
    private MockObject&CustomerService $customerService;
    private MockObject&SubscriptionService $subscriptionService;
    private MockObject&SessionService $sessionService; // Checkout Session Service

    private StripePaymentService $stripePaymentService;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->stripeClient = $this->createMock(StripeClient::class);
        
        // Mock Stripe Services
        $this->customerService = $this->createMock(CustomerService::class);
        $this->subscriptionService = $this->createMock(SubscriptionService::class);
        $this->sessionService = $this->createMock(SessionService::class);
        
        // Wire up the mock client properties to return our mock services
        // StripeClient uses __get to access services, so we need to ensure the mocks are returned
        $this->stripeClient->customers = $this->customerService;
        $this->stripeClient->subscriptions = $this->subscriptionService;
        // Accessing nested services like checkout->sessions is tricky with mocks
        // We will handle it by mocking the property access if possible or designing the test to allow it.
        // For 'checkout->sessions', we need a mock for 'CheckoutServiceFactory' or similar?
        // Actually, $stripeClient->checkout is a ServiceFactory.
        // Simplified approach: We assume StripeClient properties are public or accessible. 
        // In reality, they are magic properties. PHPUnit mocks of classes with magic methods can be tricky.
        // However, StripeClient HAS these as real properties in recent versions or via __get.
        // Let's rely on standard property assignment which works on PHP objects unless __set prevents it.
        
        // Create an intermediate mock for checkout
        $checkoutServiceFactory = $this->createMock(\Stripe\Service\Checkout\CheckoutServiceFactory::class);
        $checkoutServiceFactory->sessions = $this->sessionService;
        $this->stripeClient->checkout = $checkoutServiceFactory;

        $this->stripePaymentService = new StripePaymentService(
            $this->stripeClient,
            'whsec_test',
            'https://test.com',
            $this->entityManager,
            $this->logger
        );
    }

    public function testCreateCustomer(): void
    {
        $user = $this->createUser();
        $expectedCustomerId = 'cus_123';
        
        $mockCustomer = new Customer($expectedCustomerId);
        
        $this->customerService
            ->expects($this->once())
            ->method('create')
            ->with($this->callback(function($params) use ($user) {
                return $params['email'] === $user->getEmail();
            }))
            ->willReturn($mockCustomer);

        $customerId = $this->stripePaymentService->createCustomer($user);
        $this->assertEquals($expectedCustomerId, $customerId);
    }

    public function testGetOrCreateCustomerReturnsExisting(): void
    {
        $user = $this->createUser();
        // Simulate existing customer ID in user settings
        $settings = new UserSettings();
        $settings->setMetadata(['stripe_customer_id' => 'cus_existing']);
        $user->setUserSettings($settings);

        $mockCustomer = new Customer('cus_existing');
        $mockCustomer->deleted = false;

        $this->customerService
            ->expects($this->once())
            ->method('retrieve')
            ->with('cus_existing')
            ->willReturn($mockCustomer);
            
        $this->customerService
            ->expects($this->never())
            ->method('create');

        $result = $this->stripePaymentService->getOrCreateCustomer($user);
        $this->assertEquals('cus_existing', $result);
    }

    public function testCreateSubscription(): void
    {
        $user = $this->createUser();
        $priceId = 'price_pro';
        
        // Mock create customer flow
        $this->customerService
            ->method('create')
            ->willReturn(new Customer('cus_new'));

        // Mock subscription creation
        $mockSubscription = new StripeSubscription('sub_123');
        $mockSubscription->customer = 'cus_new';
        $mockSubscription->currency = 'gbp';
        $mockSubscription->current_period_start = time();
        $mockSubscription->current_period_end = time() + 30*86400;
        $mockSubscription->items = (object)['data' => [
            (object)['price' => (object)['unit_amount' => 1000, 'id' => $priceId]]
        ]];

        $this->subscriptionService
            ->expects($this->once())
            ->method('create')
            ->willReturn($mockSubscription);

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(Subscription::class));
            
        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $result = $this->stripePaymentService->createSubscription($user, $priceId);
        
        $this->assertInstanceOf(Subscription::class, $result);
        $this->assertEquals('sub_123', $result->getMetadata()['stripe_subscription_id']);
    }

    public function testCancelSubscription(): void
    {
        $subId = 'sub_cancel';
        $mockSubscription = $this->createMock(StripeSubscription::class);
        
        $this->subscriptionService
            ->expects($this->once())
            ->method('retrieve')
            ->with($subId)
            ->willReturn($mockSubscription);

        $mockSubscription
            ->expects($this->once())
            ->method('cancel');

        $this->stripePaymentService->cancelSubscription($subId);
    }

    public function testCreateCheckoutSession(): void
    {
        $user = $this->createUser();
        
        $this->customerService
            ->method('create')
            ->willReturn(new Customer('cus_check'));

        $mockSession = new Session('sess_123');
        $mockSession->url = 'https://checkout.stripe.com/pay/sess_123';

        $this->sessionService
            ->expects($this->once())
            ->method('create')
            ->willReturn($mockSession);

        $url = $this->stripePaymentService->createCheckoutSession($user, 'price_123');
        $this->assertEquals($mockSession->url, $url);
    }

    private function createUser(): User
    {
        $user = new User();
        // Use reflection to set ID
        $ref = new \ReflectionClass($user);
        $prop = $ref->getProperty('id');
        $prop->setAccessible(true);
        $prop->setValue($user, 1);
        
        $user->setEmail('test@test.com');
        $user->setFirstName('Test');
        $user->setLastName('User');
        return $user;
    }
}