<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Entity\UserTrustedDevice;
use App\Auth\Repository\UserTrustedDeviceRepository;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

class TrustedDeviceService
{
    private const TOKEN_LENGTH = 64;
    private const TRUST_DURATION_DAYS = 30;
    public const COOKIE_NAME = 'trusted_device_token';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserTrustedDeviceRepository $trustedDeviceRepository,
    ) {}

    /**
     * Check if the current device is trusted for the user.
     */
    public function isTrusted(User $user, Request $request): bool
    {
        $token = $request->cookies->get(self::COOKIE_NAME);
        
        if (!$token) {
            return false;
        }

        $device = $this->trustedDeviceRepository->findValidByTokenHash($this->hashToken($token));

        if (!$device) {
            return false;
        }

        if ($device->getUser()->getId() !== $user->getId()) {
            return false;
        }

        // Update last used time
        $device->setLastUsedAt(new \DateTimeImmutable());
        $this->entityManager->flush();

        return true;
    }

    /**
     * Trust the current device.
     * @return string The token to set as a cookie
     */
    public function trustDevice(User $user, Request $request, string $deviceName = null): string
    {
        $token = $this->generateToken();
        $userAgent = $request->headers->get('User-Agent', 'Unknown');
        
        if (!$deviceName) {
            $deviceName = $this->parseDeviceName($userAgent);
        }

        $trustedDevice = new UserTrustedDevice();
        $trustedDevice->setUser($user);
        $trustedDevice->setTokenHash($this->hashToken($token));
        $trustedDevice->setDeviceName($deviceName);
        $trustedDevice->setUserAgent($userAgent);
        $trustedDevice->setIpAddress($request->getClientIp());
        $trustedDevice->setExpiresAt((new \DateTimeImmutable())->modify('+' . self::TRUST_DURATION_DAYS . ' days'));
        $trustedDevice->setLastUsedAt(new \DateTimeImmutable());

        $this->entityManager->persist($trustedDevice);
        $this->entityManager->flush();

        return $token;
    }

    /**
     * Revoke trust for a specific device.
     */
    public function revokeDevice(int $deviceId, User $user): bool
    {
        $device = $this->trustedDeviceRepository->find($deviceId);

        if (!$device || $device->getUser()->getId() !== $user->getId()) {
            return false;
        }

        $this->entityManager->remove($device);
        $this->entityManager->flush();

        return true;
    }

    /**
     * Revoke trust for the current device.
     */
    public function revokeCurrentDevice(User $user, Request $request): bool
    {
        $token = $request->cookies->get(self::COOKIE_NAME);
        
        if (!$token) {
            return false;
        }

        $device = $this->trustedDeviceRepository->findByTokenHash($this->hashToken($token));

        if (!$device || $device->getUser()->getId() !== $user->getId()) {
            return false;
        }

        $this->entityManager->remove($device);
        $this->entityManager->flush();

        return true;
    }

    /**
     * Revoke all trusted devices for a user.
     */
    public function revokeAllDevices(User $user): void
    {
        $devices = $this->trustedDeviceRepository->findByUser($user);

        foreach ($devices as $device) {
            $this->entityManager->remove($device);
        }

        $this->entityManager->flush();
    }

    /**
     * Get all active trusted devices for a user.
     * @return UserTrustedDevice[]
     */
    public function getActiveDevices(User $user): array
    {
        return $this->trustedDeviceRepository->findActiveByUser($user);
    }

    /**
     * Get cookie expiration timestamp.
     */
    public function getCookieExpiration(): int
    {
        return (new \DateTimeImmutable())
            ->modify('+' . self::TRUST_DURATION_DAYS . ' days')
            ->getTimestamp();
    }

    private function generateToken(): string
    {
        return bin2hex(random_bytes(self::TOKEN_LENGTH / 2));
    }

    private function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function parseDeviceName(string $userAgent): string
    {
        // Simple device name parsing
        if (str_contains($userAgent, 'iPhone')) {
            return 'iPhone';
        }
        if (str_contains($userAgent, 'iPad')) {
            return 'iPad';
        }
        if (str_contains($userAgent, 'Android')) {
            if (str_contains($userAgent, 'Mobile')) {
                return 'Android Phone';
            }
            return 'Android Tablet';
        }
        if (str_contains($userAgent, 'Mac OS X')) {
            return 'Mac';
        }
        if (str_contains($userAgent, 'Windows')) {
            return 'Windows PC';
        }
        if (str_contains($userAgent, 'Linux')) {
            return 'Linux';
        }

        return 'Unknown Device';
    }
}
