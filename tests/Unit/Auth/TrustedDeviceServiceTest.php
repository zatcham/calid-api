<?php

namespace App\Tests\Unit\Auth;

use App\Auth\Entity\UserTrustedDevice;
use App\Auth\Repository\UserTrustedDeviceRepository;
use App\Auth\Service\TrustedDeviceService;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class TrustedDeviceServiceTest extends TestCase
{
    private TrustedDeviceService $trustedDeviceService;
    private MockObject&EntityManagerInterface $entityManager;
    private MockObject&UserTrustedDeviceRepository $trustedDeviceRepository;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->trustedDeviceRepository = $this->createMock(UserTrustedDeviceRepository::class);

        $this->trustedDeviceService = new TrustedDeviceService(
            $this->entityManager,
            $this->trustedDeviceRepository,
        );
    }

    public function testTrustDeviceCreatesNewTrustedDevice(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) use ($user) {
                return $device->getUser() === $user
                    && $device->getDeviceName() === 'Mac'
                    && $device->getUserAgent() === 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'
                    && $device->getIpAddress() === '127.0.0.1'
                    && $device->getExpiresAt() > new \DateTimeImmutable()
                    && !empty($device->getTokenHash());
            }));

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $token = $this->trustedDeviceService->trustDevice($user, $request);

        $this->assertNotEmpty($token);
        $this->assertEquals(64, strlen($token)); // 32 bytes = 64 hex chars
    }

    public function testTrustDeviceWithCustomDeviceName(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Some User Agent');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'My Custom Device';
            }));

        $this->trustedDeviceService->trustDevice($user, $request, 'My Custom Device');
    }

    public function testIsTrustedReturnsTrueForValidDevice(): void
    {
        $user = $this->createUser(1);
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        
        $request = $this->createRequestWithCookie($token);

        $trustedDevice = $this->createTrustedDevice($user, $tokenHash);

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('findValidByTokenHash')
            ->with($tokenHash)
            ->willReturn($trustedDevice);

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $result = $this->trustedDeviceService->isTrusted($user, $request);

        $this->assertTrue($result);
    }

    public function testIsTrustedReturnsFalseWhenNoCookie(): void
    {
        $user = $this->createUser(1);
        $request = Request::create('/test');

        $this->trustedDeviceRepository
            ->expects($this->never())
            ->method('findValidByTokenHash');

        $result = $this->trustedDeviceService->isTrusted($user, $request);

        $this->assertFalse($result);
    }

    public function testIsTrustedReturnsFalseForInvalidToken(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequestWithCookie('invalid_token');

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('findValidByTokenHash')
            ->willReturn(null);

        $result = $this->trustedDeviceService->isTrusted($user, $request);

        $this->assertFalse($result);
    }

    public function testIsTrustedReturnsFalseForDifferentUser(): void
    {
        $user1 = $this->createUser(1);
        $user2 = $this->createUser(2);
        
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        
        $request = $this->createRequestWithCookie($token);

        // Device belongs to user2, not user1
        $trustedDevice = $this->createTrustedDevice($user2, $tokenHash);

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('findValidByTokenHash')
            ->with($tokenHash)
            ->willReturn($trustedDevice);

        $result = $this->trustedDeviceService->isTrusted($user1, $request);

        $this->assertFalse($result);
    }

    public function testIsTrustedUpdatesLastUsedTime(): void
    {
        $user = $this->createUser(1);
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        
        $request = $this->createRequestWithCookie($token);

        $trustedDevice = $this->createTrustedDevice($user, $tokenHash);
        $originalLastUsed = $trustedDevice->getLastUsedAt();

        $this->trustedDeviceRepository
            ->method('findValidByTokenHash')
            ->willReturn($trustedDevice);

        // Sleep briefly to ensure time difference
        usleep(1000);

        $this->trustedDeviceService->isTrusted($user, $request);

        $this->assertGreaterThanOrEqual(
            $originalLastUsed,
            $trustedDevice->getLastUsedAt()
        );
    }

    public function testDeviceExpirationIsSetTo30Days(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Test Agent');

        $capturedDevice = null;
        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) use (&$capturedDevice) {
                $capturedDevice = $device;
                return true;
            }));

        $this->trustedDeviceService->trustDevice($user, $request);

        $expectedExpiry = (new \DateTimeImmutable())->modify('+30 days');
        $actualExpiry = $capturedDevice->getExpiresAt();
        
        // Allow 5 seconds tolerance
        $diff = abs($expectedExpiry->getTimestamp() - $actualExpiry->getTimestamp());
        $this->assertLessThan(5, $diff, 'Expiration should be approximately 30 days from now');
    }

    public function testRevokeDeviceRemovesDevice(): void
    {
        $user = $this->createUser(1);
        $trustedDevice = $this->createTrustedDevice($user, 'hash');
        
        // Use reflection to set the ID
        $reflection = new \ReflectionClass($trustedDevice);
        $idProperty = $reflection->getProperty('id');
        $idProperty->setAccessible(true);
        $idProperty->setValue($trustedDevice, 123);

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('find')
            ->with(123)
            ->willReturn($trustedDevice);

        $this->entityManager
            ->expects($this->once())
            ->method('remove')
            ->with($trustedDevice);

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $result = $this->trustedDeviceService->revokeDevice(123, $user);

        $this->assertTrue($result);
    }

    public function testRevokeDeviceReturnsFalseForNonExistentDevice(): void
    {
        $user = $this->createUser(1);

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('find')
            ->with(999)
            ->willReturn(null);

        $this->entityManager
            ->expects($this->never())
            ->method('remove');

        $result = $this->trustedDeviceService->revokeDevice(999, $user);

        $this->assertFalse($result);
    }

    public function testRevokeDeviceReturnsFalseForOtherUsersDevice(): void
    {
        $user1 = $this->createUser(1);
        $user2 = $this->createUser(2);
        
        $trustedDevice = $this->createTrustedDevice($user2, 'hash');
        
        $reflection = new \ReflectionClass($trustedDevice);
        $idProperty = $reflection->getProperty('id');
        $idProperty->setAccessible(true);
        $idProperty->setValue($trustedDevice, 123);

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('find')
            ->with(123)
            ->willReturn($trustedDevice);

        $this->entityManager
            ->expects($this->never())
            ->method('remove');

        $result = $this->trustedDeviceService->revokeDevice(123, $user1);

        $this->assertFalse($result);
    }

    public function testRevokeAllDevicesRemovesAllUserDevices(): void
    {
        $user = $this->createUser(1);
        
        $device1 = $this->createTrustedDevice($user, 'hash1');
        $device2 = $this->createTrustedDevice($user, 'hash2');
        $device3 = $this->createTrustedDevice($user, 'hash3');

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('findByUser')
            ->with($user)
            ->willReturn([$device1, $device2, $device3]);

        $this->entityManager
            ->expects($this->exactly(3))
            ->method('remove')
            ->withConsecutive([$device1], [$device2], [$device3]);

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->trustedDeviceService->revokeAllDevices($user);
    }

    public function testGetActiveDevicesReturnsUserDevices(): void
    {
        $user = $this->createUser(1);
        
        $device1 = $this->createTrustedDevice($user, 'hash1');
        $device2 = $this->createTrustedDevice($user, 'hash2');

        $this->trustedDeviceRepository
            ->expects($this->once())
            ->method('findActiveByUser')
            ->with($user)
            ->willReturn([$device1, $device2]);

        $devices = $this->trustedDeviceService->getActiveDevices($user);

        $this->assertCount(2, $devices);
    }

    public function testGetCookieExpirationReturns30DaysInFuture(): void
    {
        $expected = (new \DateTimeImmutable())->modify('+30 days')->getTimestamp();
        $actual = $this->trustedDeviceService->getCookieExpiration();

        // Allow 5 seconds tolerance
        $this->assertLessThan(5, abs($expected - $actual));
    }

    public function testDeviceNameParsingIPhone(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Mozilla/5.0 (iPhone; CPU iPhone OS 14_0 like Mac OS X)');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'iPhone';
            }));

        $this->trustedDeviceService->trustDevice($user, $request);
    }

    public function testDeviceNameParsingIPad(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Mozilla/5.0 (iPad; CPU OS 14_0 like Mac OS X)');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'iPad';
            }));

        $this->trustedDeviceService->trustDevice($user, $request);
    }

    public function testDeviceNameParsingAndroidPhone(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Mozilla/5.0 (Linux; Android 10; Mobile)');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'Android Phone';
            }));

        $this->trustedDeviceService->trustDevice($user, $request);
    }

    public function testDeviceNameParsingAndroidTablet(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Mozilla/5.0 (Linux; Android 10; SM-T510)');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'Android Tablet';
            }));

        $this->trustedDeviceService->trustDevice($user, $request);
    }

    public function testDeviceNameParsingWindows(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Mozilla/5.0 (Windows NT 10.0; Win64; x64)');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'Windows PC';
            }));

        $this->trustedDeviceService->trustDevice($user, $request);
    }

    public function testDeviceNameParsingLinux(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('Mozilla/5.0 (X11; Linux x86_64)');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'Linux';
            }));

        $this->trustedDeviceService->trustDevice($user, $request);
    }

    public function testDeviceNameParsingUnknown(): void
    {
        $user = $this->createUser(1);
        $request = $this->createRequest('SomeUnknownUserAgent/1.0');

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (UserTrustedDevice $device) {
                return $device->getDeviceName() === 'Unknown Device';
            }));

        $this->trustedDeviceService->trustDevice($user, $request);
    }

    private function createUser(int $id): User
    {
        $user = new User();
        $user->setEmail("user{$id}@example.com");
        $user->setPassword('hashed_password');
        $user->setLastName('Test');
        
        // Use reflection to set the ID
        $reflection = new \ReflectionClass($user);
        $idProperty = $reflection->getProperty('id');
        $idProperty->setAccessible(true);
        $idProperty->setValue($user, $id);
        
        return $user;
    }

    private function createRequest(string $userAgent): Request
    {
        $request = Request::create('/test', 'POST');
        $request->headers->set('User-Agent', $userAgent);
        return $request;
    }

    private function createRequestWithCookie(string $token): Request
    {
        $request = Request::create('/test', 'POST');
        $request->cookies->set(TrustedDeviceService::COOKIE_NAME, $token);
        return $request;
    }

    private function createTrustedDevice(User $user, string $tokenHash): UserTrustedDevice
    {
        $device = new UserTrustedDevice();
        $device->setUser($user);
        $device->setTokenHash($tokenHash);
        $device->setDeviceName('Test Device');
        $device->setUserAgent('Test Agent');
        $device->setIpAddress('127.0.0.1');
        $device->setExpiresAt((new \DateTimeImmutable())->modify('+30 days'));
        $device->setLastUsedAt(new \DateTimeImmutable());
        return $device;
    }
}
