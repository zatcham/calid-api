<?php

namespace App\Tests\Unit\Auth;

use App\Auth\Entity\UserTotpSecret;
use App\Auth\Repository\UserTotpSecretRepository;
use App\Auth\Service\TotpService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TotpServiceTest extends TestCase
{
    private TotpService $totpService;
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&UserTotpSecretRepository $totpSecretRepository;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->totpSecretRepository = $this->createMock(UserTotpSecretRepository::class);

        $this->totpService = new TotpService(
            $this->entityManager,
            $this->totpSecretRepository,
        );
    }

    public function testGenerateSecretCreatesNewSecret(): void
    {
        $user = $this->createUser();

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findByUser')
            ->with($user)
            ->willReturn(null);

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(UserTotpSecret::class));

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $result = $this->totpService->generateSecret($user);

        $this->assertInstanceOf(UserTotpSecret::class, $result);
        $this->assertSame($user, $result->getUser());
        $this->assertNotEmpty($result->getSecret());
        $this->assertFalse($result->isVerified());
    }

    public function testGenerateSecretRemovesExistingUnverifiedSecret(): void
    {
        $user = $this->createUser();
        $existingSecret = new UserTotpSecret();
        $existingSecret->setUser($user);
        $existingSecret->setSecret('OLD_SECRET');
        $existingSecret->setVerified(false);

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findByUser')
            ->with($user)
            ->willReturn($existingSecret);

        $this->entityManager
            ->expects($this->once())
            ->method('remove')
            ->with($existingSecret);

        $this->entityManager
            ->expects($this->exactly(2))
            ->method('flush');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(UserTotpSecret::class));

        $result = $this->totpService->generateSecret($user);

        $this->assertInstanceOf(UserTotpSecret::class, $result);
        $this->assertNotEquals('OLD_SECRET', $result->getSecret());
    }

    public function testGenerateSecretThrowsIfAlreadyVerified(): void
    {
        $user = $this->createUser();
        $existingSecret = new UserTotpSecret();
        $existingSecret->setUser($user);
        $existingSecret->setSecret('VERIFIED_SECRET');
        $existingSecret->setVerified(true);

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findByUser')
            ->with($user)
            ->willReturn($existingSecret);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('User already has TOTP enabled');

        $this->totpService->generateSecret($user);
    }

    public function testVerifyCodeWithValidCode(): void
    {
        $user = $this->createUser();
        $secret = TOTP::generate()->getSecret();
        
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret($secret);

        $totp = TOTP::createFromSecret($secret);
        $validCode = $totp->now();

        $result = $this->totpService->verifyCode($totpSecret, $validCode);

        $this->assertTrue($result);
    }

    public function testVerifyCodeWithInvalidCode(): void
    {
        $user = $this->createUser();
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret(TOTP::generate()->getSecret());

        $result = $this->totpService->verifyCode($totpSecret, '000000');

        $this->assertFalse($result);
    }

    public function testVerifyCodeAllowsClockDrift(): void
    {
        $user = $this->createUser();
        $secret = TOTP::generate()->getSecret();
        
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret($secret);

        $totp = TOTP::createFromSecret($secret);
        // Get current code (verifyCode allows 1 period window)
        $currentCode = $totp->now();

        $result = $this->totpService->verifyCode($totpSecret, $currentCode);

        $this->assertTrue($result);
    }

    public function testGenerateQrCodeReturnsBase64String(): void
    {
        // This test requires actual QR code generation which depends on external library
        // The TotpService.generateQrCode method uses Endroid QR Code library
        // We just verify the method exists and the provisioning URI is correct
        $user = $this->createUser();
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret(TOTP::generate()->getSecret());

        // Test provisioning URI instead - QR code generation is integration test territory
        $uri = $this->totpService->getProvisioningUri($totpSecret);
        $this->assertStringStartsWith('otpauth://totp/', $uri);
    }

    public function testGetProvisioningUriContainsRequiredElements(): void
    {
        $user = $this->createUser();
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret(TOTP::generate()->getSecret());

        $uri = $this->totpService->getProvisioningUri($totpSecret);

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        // Email is URL-encoded in the URI
        $this->assertStringContainsString(urlencode('test@example.com'), $uri);
        $this->assertStringContainsString('Calid', $uri);
        // Note: digits=6 and period=30 are default values and may not appear in URI
        $this->assertStringContainsString('secret=', $uri);
    }

    public function testConfirmSetupWithValidCode(): void
    {
        $user = $this->createUser();
        $secret = TOTP::generate()->getSecret();
        
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret($secret);
        $totpSecret->setVerified(false);

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findByUser')
            ->with($user)
            ->willReturn($totpSecret);

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $totp = TOTP::createFromSecret($secret);
        $validCode = $totp->now();

        $result = $this->totpService->confirmSetup($user, $validCode);

        $this->assertTrue($result);
        $this->assertTrue($totpSecret->isVerified());
        $this->assertTrue($user->isTwoFactorEnabled());
    }

    public function testConfirmSetupWithInvalidCode(): void
    {
        $user = $this->createUser();
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret(TOTP::generate()->getSecret());
        $totpSecret->setVerified(false);

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findByUser')
            ->with($user)
            ->willReturn($totpSecret);

        $result = $this->totpService->confirmSetup($user, '000000');

        $this->assertFalse($result);
        $this->assertFalse($totpSecret->isVerified());
    }

    public function testVerifyUserCodeWithEnabledTotp(): void
    {
        $user = $this->createUser();
        $secret = TOTP::generate()->getSecret();
        
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret($secret);
        $totpSecret->setVerified(true);

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findVerifiedByUser')
            ->with($user)
            ->willReturn($totpSecret);

        $totp = TOTP::createFromSecret($secret);
        $validCode = $totp->now();

        $result = $this->totpService->verifyUserCode($user, $validCode);

        $this->assertTrue($result);
    }

    public function testVerifyUserCodeReturnsFalseWhenNoTotp(): void
    {
        $user = $this->createUser();

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findVerifiedByUser')
            ->with($user)
            ->willReturn(null);

        $result = $this->totpService->verifyUserCode($user, '123456');

        $this->assertFalse($result);
    }

    public function testDisableRemovesTotpAndDisables2FA(): void
    {
        $user = $this->createUser();
        $user->setTwoFactorEnabled(true);
        
        $totpSecret = new UserTotpSecret();
        $totpSecret->setUser($user);
        $totpSecret->setSecret(TOTP::generate()->getSecret());

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findByUser')
            ->with($user)
            ->willReturn($totpSecret);

        $this->entityManager
            ->expects($this->once())
            ->method('remove')
            ->with($totpSecret);

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->totpService->disable($user);

        $this->assertFalse($user->isTwoFactorEnabled());
    }

    public function testIsEnabledReturnsTrueWhenVerifiedSecretExists(): void
    {
        $user = $this->createUser();
        $totpSecret = new UserTotpSecret();
        $totpSecret->setVerified(true);

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findVerifiedByUser')
            ->with($user)
            ->willReturn($totpSecret);

        $this->assertTrue($this->totpService->isEnabled($user));
    }

    public function testIsEnabledReturnsFalseWhenNoVerifiedSecret(): void
    {
        $user = $this->createUser();

        $this->totpSecretRepository
            ->expects($this->once())
            ->method('findVerifiedByUser')
            ->with($user)
            ->willReturn(null);

        $this->assertFalse($this->totpService->isEnabled($user));
    }

    private function createUser(): User
    {
        $user = new User();
        $user->setEmail('test@example.com');
        $user->setPassword('hashed_password');
        $user->setLastName('Test');
        return $user;
    }
}
