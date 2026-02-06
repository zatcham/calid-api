<?php

namespace App\Tests\Functional\Auth;

use App\Auth\Entity\TwoFactorEmailCode;
use App\Auth\Entity\UserRecoveryCode;
use App\Auth\Entity\UserTotpSecret;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class TwoFactorAuthenticationTest extends WebTestCase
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
        parent::tearDown();
        $this->entityManager->close();
    }

    public function testLoginWithout2FAReturnsTokens(): void
    {
        $user = $this->createTestUser('no2fa@test.com', false);

        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'no2fa@test.com',
            'password' => 'password123',
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('token', $data);
        $this->assertArrayHasKey('refresh_token', $data);

        $this->cleanupUser($user);
    }

    public function testLoginWith2FAReturnsChallengeToken(): void
    {
        $user = $this->createTestUser('2fa@test.com', true);
        $this->enableTotpForUser($user);

        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => '2fa@test.com',
            'password' => 'password123',
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['twoFactorRequired']);
        $this->assertArrayHasKey('challengeToken', $data);
        $this->assertArrayHasKey('methods', $data);
        $this->assertTrue($data['methods']['totp']);
        $this->assertTrue($data['methods']['email']);

        $this->cleanupUser($user);
    }

    public function testLoginWithInvalidCredentials(): void
    {
        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'nonexistent@test.com',
            'password' => 'wrongpassword',
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(401, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
    }

    public function testTotpSetupReturnsQrCodeAndSecret(): void
    {
        $user = $this->createTestUser('setup@test.com', false);
        $this->client->loginUser($user);

        $this->client->request('POST', '/api/auth/2fa/totp/setup');

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('secret', $data);
        $this->assertArrayHasKey('qrCode', $data);
        $this->assertArrayHasKey('provisioningUri', $data);
        
        // Verify QR code is base64
        $this->assertNotFalse(base64_decode($data['qrCode'], true));
        
        // Verify provisioning URI format
        $this->assertStringStartsWith('otpauth://totp/', $data['provisioningUri']);

        $this->cleanupUser($user);
    }

    public function testTotpConfirmWithValidCode(): void
    {
        $user = $this->createTestUser('confirm@test.com', false);
        $this->client->loginUser($user);

        // First setup TOTP
        $this->client->request('POST', '/api/auth/2fa/totp/setup');
        $setupData = json_decode($this->client->getResponse()->getContent(), true);
        $secret = $setupData['secret'];

        // Generate valid code
        $totp = TOTP::createFromSecret($secret);
        $validCode = $totp->now();

        // Confirm setup
        $this->client->request('POST', '/api/auth/2fa/totp/confirm', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['code' => $validCode]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('recoveryCodes', $data);
        $this->assertCount(10, $data['recoveryCodes']);

        $this->cleanupUser($user);
    }

    public function testTotpConfirmWithInvalidCode(): void
    {
        $user = $this->createTestUser('invalid@test.com', false);
        $this->client->loginUser($user);

        // Setup TOTP
        $this->client->request('POST', '/api/auth/2fa/totp/setup');

        // Try to confirm with invalid code
        $this->client->request('POST', '/api/auth/2fa/totp/confirm', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['code' => '000000']));

        $response = $this->client->getResponse();
        $this->assertEquals(400, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);

        $this->cleanupUser($user);
    }

    public function testVerifyWithValidTotpCode(): void
    {
        $user = $this->createTestUser('verify@test.com', true);
        $totpSecret = $this->enableTotpForUser($user);

        // Login to get challenge token
        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'verify@test.com',
            'password' => 'password123',
        ]));

        $loginData = json_decode($this->client->getResponse()->getContent(), true);
        $challengeToken = $loginData['challengeToken'];

        // Generate valid TOTP code
        $totp = TOTP::createFromSecret($totpSecret->getSecret());
        $validCode = $totp->now();

        // Verify
        $this->client->request('POST', '/api/auth/2fa/verify', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'challengeToken' => $challengeToken,
            'code' => $validCode,
            'method' => 'totp',
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('token', $data);
        $this->assertArrayHasKey('refresh_token', $data);

        $this->cleanupUser($user);
    }

    public function testVerifyWithInvalidChallengeToken(): void
    {
        $this->client->request('POST', '/api/auth/2fa/verify', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'challengeToken' => 'invalid_token',
            'code' => '123456',
            'method' => 'totp',
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(401, $response->getStatusCode());
    }

    public function testSendEmailCode(): void
    {
        $user = $this->createTestUser('email@test.com', true);
        $this->enableTotpForUser($user);

        // Login to get challenge token
        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'email@test.com',
            'password' => 'password123',
        ]));

        $loginData = json_decode($this->client->getResponse()->getContent(), true);
        $challengeToken = $loginData['challengeToken'];

        // Request email code
        $this->client->request('POST', '/api/auth/2fa/email/send', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'challengeToken' => $challengeToken,
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success']);

        $this->cleanupUser($user);
    }

    public function testVerifyWithEmailCode(): void
    {
        $user = $this->createTestUser('emailverify@test.com', true);
        $this->enableTotpForUser($user);

        // Login to get challenge token
        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'emailverify@test.com',
            'password' => 'password123',
        ]));

        $loginData = json_decode($this->client->getResponse()->getContent(), true);
        $challengeToken = $loginData['challengeToken'];

        // Create email code directly in database for testing
        $plainCode = '123456';
        $emailCode = new TwoFactorEmailCode();
        $emailCode->setUser($user);
        $emailCode->setCodeHash(hash('sha256', $plainCode));
        $emailCode->setExpiresAt((new \DateTimeImmutable())->modify('+10 minutes'));
        $this->entityManager->persist($emailCode);
        $this->entityManager->flush();

        // Verify with email code
        $this->client->request('POST', '/api/auth/2fa/verify', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'challengeToken' => $challengeToken,
            'code' => $plainCode,
            'method' => 'email',
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('token', $data);

        $this->cleanupUser($user);
    }

    public function testVerifyWithRecoveryCode(): void
    {
        $user = $this->createTestUser('recovery@test.com', true);
        $this->enableTotpForUser($user);

        // Create recovery code
        $plainCode = 'ABCD-EFGH-IJKL-MNOP';
        $normalizedCode = 'ABCDEFGHIJKLMNOP';
        $recoveryCode = new UserRecoveryCode();
        $recoveryCode->setUser($user);
        $recoveryCode->setCodeHash(hash('sha256', $normalizedCode));
        $this->entityManager->persist($recoveryCode);
        $this->entityManager->flush();

        // Login to get challenge token
        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'recovery@test.com',
            'password' => 'password123',
        ]));

        $loginData = json_decode($this->client->getResponse()->getContent(), true);
        $challengeToken = $loginData['challengeToken'];

        // Verify with recovery code
        $this->client->request('POST', '/api/auth/2fa/verify', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'challengeToken' => $challengeToken,
            'code' => $plainCode,
            'method' => 'recovery',
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('token', $data);
        $this->assertArrayHasKey('recoveryCodesRemaining', $data);

        $this->cleanupUser($user);
    }

    public function testTrustDeviceDuringVerification(): void
    {
        $user = $this->createTestUser('trust@test.com', true);
        $totpSecret = $this->enableTotpForUser($user);

        // Login
        $this->client->request('POST', '/api/auth/2fa/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'trust@test.com',
            'password' => 'password123',
        ]));

        $loginData = json_decode($this->client->getResponse()->getContent(), true);
        $challengeToken = $loginData['challengeToken'];

        // Verify with trust device flag
        $totp = TOTP::createFromSecret($totpSecret->getSecret());
        $this->client->request('POST', '/api/auth/2fa/verify', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'challengeToken' => $challengeToken,
            'code' => $totp->now(),
            'method' => 'totp',
            'trustDevice' => true,
        ]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        // Check for trusted device cookie
        $cookies = $response->headers->getCookies();
        $trustedCookie = null;
        foreach ($cookies as $cookie) {
            if ($cookie->getName() === 'trusted_device_token') {
                $trustedCookie = $cookie;
                break;
            }
        }
        $this->assertNotNull($trustedCookie, 'Trusted device cookie should be set');

        $this->cleanupUser($user);
    }

    public function test2FAStatusEndpoint(): void
    {
        $user = $this->createTestUser('status@test.com', true);
        $this->enableTotpForUser($user);
        $this->client->loginUser($user);

        $this->client->request('GET', '/api/auth/2fa/status');

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['twoFactorEnabled']);
        $this->assertTrue($data['totpEnabled']);
        $this->assertArrayHasKey('recoveryCodesRemaining', $data);

        $this->cleanupUser($user);
    }

    public function testDisableTotp(): void
    {
        $user = $this->createTestUser('disable@test.com', true);
        $totpSecret = $this->enableTotpForUser($user);
        $this->client->loginUser($user);

        // Generate valid TOTP code
        $totp = TOTP::createFromSecret($totpSecret->getSecret());
        $validCode = $totp->now();

        $this->client->request('DELETE', '/api/auth/2fa/totp', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['code' => $validCode]));

        $response = $this->client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertTrue($data['success']);

        // Verify 2FA is disabled
        $this->entityManager->refresh($user);
        $this->assertFalse($user->isTwoFactorEnabled());

        $this->cleanupUser($user);
    }

    private function createTestUser(string $email, bool $twoFactorEnabled): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setLastName('Test');
        $user->setVerified(true);
        $user->setTwoFactorEnabled($twoFactorEnabled);
        $user->setPassword($this->passwordHasher->hashPassword($user, 'password123'));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function enableTotpForUser(User $user): UserTotpSecret
    {
        $totp = TOTP::generate();
        
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret($totp->getSecret());
        $totpSecret->setVerified(true);

        $this->entityManager->persist($totpSecret);
        $this->entityManager->flush();

        return $totpSecret;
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
        
        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }
}
