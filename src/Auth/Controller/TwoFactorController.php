<?php

namespace App\Auth\Controller;

use App\Auth\Service\EmailCodeService;
use App\Auth\Service\RecoveryCodeService;
use App\Auth\Service\TotpService;
use App\Auth\Service\TrustedDeviceService;
use App\User\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/auth/2fa', name: 'api.auth.2fa.')]
class TwoFactorController extends AbstractController
{
    public function __construct(
        private readonly TotpService $totpService,
        private readonly RecoveryCodeService $recoveryCodeService,
        private readonly TrustedDeviceService $trustedDeviceService,
    ) {}

    #[Route('/status', name: 'status', methods: ['GET'])]
    public function status(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'twoFactorEnabled' => $user->isTwoFactorEnabled(),
            'totpEnabled' => $this->totpService->isEnabled($user),
            'recoveryCodesRemaining' => $this->recoveryCodeService->getRemainingCount($user),
        ]);
    }

    #[Route('/totp/setup', name: 'totp.setup', methods: ['POST'])]
    public function setupTotp(#[CurrentUser] User $user): JsonResponse
    {
        try {
            $totpSecret = $this->totpService->generateSecret($user);
            $qrCode = $this->totpService->generateQrCode($totpSecret);
            $provisioningUri = $this->totpService->getProvisioningUri($totpSecret);

            return $this->json([
                'secret' => $totpSecret->getSecret(),
                'qrCode' => $qrCode,
                'provisioningUri' => $provisioningUri,
            ]);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }

    #[Route('/totp/confirm', name: 'totp.confirm', methods: ['POST'])]
    public function confirmTotp(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? '';

        if (!$this->totpService->confirmSetup($user, $code)) {
            return $this->json(['error' => 'Invalid code'], Response::HTTP_BAD_REQUEST);
        }

        // Generate recovery codes
        $recoveryCodes = $this->recoveryCodeService->generateCodes($user);

        return $this->json([
            'success' => true,
            'recoveryCodes' => $recoveryCodes,
            'message' => 'Two-factor authentication enabled. Save your recovery codes securely.',
        ]);
    }

    #[Route('/totp', name: 'totp.disable', methods: ['DELETE'])]
    public function disableTotp(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? '';

        // Verify current TOTP code before disabling
        if (!$this->totpService->verifyUserCode($user, $code)) {
            return $this->json(['error' => 'Invalid code'], Response::HTTP_BAD_REQUEST);
        }

        $this->totpService->disable($user);

        // Revoke all trusted devices when 2FA is disabled
        $this->trustedDeviceService->revokeAllDevices($user);

        return $this->json(['success' => true, 'message' => 'Two-factor authentication disabled']);
    }

    #[Route('/recovery/regenerate', name: 'recovery.regenerate', methods: ['POST'])]
    public function regenerateRecoveryCodes(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? '';

        // Verify current TOTP code before regenerating
        if (!$this->totpService->verifyUserCode($user, $code)) {
            return $this->json(['error' => 'Invalid code'], Response::HTTP_BAD_REQUEST);
        }

        $recoveryCodes = $this->recoveryCodeService->generateCodes($user);

        return $this->json([
            'recoveryCodes' => $recoveryCodes,
            'message' => 'New recovery codes generated. Previous codes are now invalid.',
        ]);
    }

    #[Route('/devices', name: 'devices.list', methods: ['GET'])]
    public function listTrustedDevices(#[CurrentUser] User $user): JsonResponse
    {
        $devices = $this->trustedDeviceService->getActiveDevices($user);

        return $this->json([
            'devices' => array_map(fn($device) => [
                'id' => $device->getId(),
                'name' => $device->getDeviceName(),
                'lastUsedAt' => $device->getLastUsedAt()?->format('c'),
                'createdAt' => $device->getCreatedAt()->format('c'),
                'expiresAt' => $device->getExpiresAt()->format('c'),
            ], $devices),
        ]);
    }

    #[Route('/device/{id}', name: 'device.revoke', methods: ['DELETE'])]
    public function revokeTrustedDevice(int $id, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->trustedDeviceService->revokeDevice($id, $user)) {
            return $this->json(['error' => 'Device not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['success' => true, 'message' => 'Device trust revoked']);
    }

    #[Route('/devices', name: 'devices.revoke_all', methods: ['DELETE'])]
    public function revokeAllTrustedDevices(#[CurrentUser] User $user): JsonResponse
    {
        $this->trustedDeviceService->revokeAllDevices($user);
        return $this->json(['success' => true, 'message' => 'All device trusts revoked']);
    }
}
