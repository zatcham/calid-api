<?php

namespace App\Tests\Functional\Device;

use App\Device\Enum\DeviceType;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class DeviceProvisioningTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private UserPasswordHasherInterface $passwordHasher;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->passwordHasher = $container->get(UserPasswordHasherInterface::class);
    }

    protected function tearDown(): void
    {
        // Simple cleanup - in a real CI env, the DB is reset per test
        parent::tearDown();
        $this->entityManager->close();
    }

    public function testProvisionDeviceSuccess(): void
    {
        $user = $this->createAndAuthenticateUser('provision_success@test.com');

        $payload = [
            'hardware_id' => 'AA:BB:CC:DD:EE:FF',
            'device_type' => 'esp32',
            'name' => 'Living Room Sensor',
            'config' => ['wifi_ssid' => 'HomeNetwork']
        ];

        $this->client->request(
            'POST', 
            '/api/v1/devices', 
            [], 
            [], 
            ['CONTENT_TYPE' => 'application/json'], 
            json_encode($payload)
        );

        $response = $this->client->getResponse();
        $this->assertEquals(Response::HTTP_CREATED, $response->getStatusCode(), $response->getContent());

        $data = json_decode($response->getContent(), true);
        
        // Assert Response Structure
        $this->assertArrayHasKey('device', $data['data']);
        $this->assertArrayHasKey('credentials', $data['data']);
        
        // Assert Device Data
        $this->assertEquals('Living Room Sensor', $data['data']['device']['name']);
        $this->assertEquals('esp32', $data['data']['device']['device_type']);
        $this->assertEquals('AA:BB:CC:DD:EE:FF', $data['data']['device']['hardware_id']);
        
        // Assert Credentials Generated
        $this->assertNotEmpty($data['data']['credentials']['api_key']);
        $this->assertNotEmpty($data['data']['credentials']['mqtt_client_id']);
    }

    public function testProvisionDeviceValidationFailure(): void
    {
        $this->createAndAuthenticateUser('provision_fail@test.com');

        // Missing hardware_id and name
        $payload = [
            'device_type' => 'esp32',
        ];

        $this->client->request(
            'POST', 
            '/api/v1/devices', 
            [], 
            [], 
            ['CONTENT_TYPE' => 'application/json'], 
            json_encode($payload)
        );

        $response = $this->client->getResponse();
        
        // Controller returns validation error response (likely 400 or 422)
        $this->assertEquals(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        if ($data === null) {
            $this->fail('Response was not valid JSON: ' . $response->getContent());
        }
        // data structure for error depends on ApiResponseTrait
        // it returns 'error' => ['code' => ..., 'message' => ...]
        $this->assertArrayHasKey('error', $data);
        // Assuming your validationErrorResponse returns a message
        // $this->assertStringContainsString('required', $data['message']); 
    }

    public function testProvisionDeviceInvalidType(): void
    {
        $this->createAndAuthenticateUser('provision_invalid_type@test.com');

        $payload = [
            'hardware_id' => '11:22:33:44:55:66',
            'device_type' => 'invalid_toaster_v1',
            'name' => 'My Toaster'
        ];

        $this->client->request(
            'POST', 
            '/api/v1/devices', 
            [], 
            [], 
            ['CONTENT_TYPE' => 'application/json'], 
            json_encode($payload)
        );

        $response = $this->client->getResponse();
        $this->assertEquals(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testUnauthenticatedAccessDenied(): void
    {
        $payload = [
            'hardware_id' => 'ZZ:YY:XX:WW:VV:UU',
            'device_type' => 'esp32',
            'name' => 'Hacker Device'
        ];

        // Request without logging in
        $this->client->request(
            'POST', 
            '/api/v1/devices', 
            [], 
            [], 
            ['CONTENT_TYPE' => 'application/json'], 
            json_encode($payload)
        );

        $response = $this->client->getResponse();
        
        // Should be 401 Unauthorized or 302 Redirect to login (depending on firewall config)
        // Given your security.yaml has 'entry_point: jwt', it should be 401.
        $this->assertContains($response->getStatusCode(), [Response::HTTP_UNAUTHORIZED, Response::HTTP_FORBIDDEN]);
    }

    // --- Helper Methods ---

    private function createAndAuthenticateUser(string $email): User
    {
        // Check if user exists to avoid unique constraint violation in repeated runs
        $existingUser = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existingUser) {
            $this->cleanupUser($existingUser);
        }

        $user = new User();
        $user->setEmail($email);
        $user->setFirstName('Test');
        $user->setLastName('Provisioner');
        $user->setRoles(['ROLE_USER']);
        
        // Password hashing
        $hashedPassword = $this->passwordHasher->hashPassword($user, 'password123');
        $user->setPassword($hashedPassword);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Authenticate the client
        $this->client->loginUser($user);

        return $user;
    }

    private function cleanupUser(User $user): void
    {
        // Remove related entities first
        $this->entityManager->createQuery('DELETE FROM App\Auth\Entity\UserTotpSecret t WHERE t.user = :user')
            ->setParameter('user', $user)
            ->execute();
        $this->entityManager->createQuery('DELETE FROM App\Auth\Entity\UserRecoveryCode r WHERE r.user = :user')
            ->setParameter('user', $user)
            ->execute();
        $this->entityManager->createQuery('DELETE FROM App\Auth\Entity\TwoFactorEmailCode e WHERE e.user = :user')
            ->setParameter('user', $user)
            ->execute();
        $this->entityManager->createQuery('DELETE FROM App\Auth\Entity\UserTrustedDevice d WHERE d.user = :user')
            ->setParameter('user', $user)
            ->execute();
        $this->entityManager->createQuery('DELETE FROM App\Device\Entity\Device d WHERE d.user = :user')
            ->setParameter('user', $user)
            ->execute();
        
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }
}
