<?php

declare(strict_types=1);

namespace App\Auth\Controller;

use App\Auth\Service\EmailCodeService;
use App\Auth\Service\RecoveryCodeService;
use App\Auth\Service\TotpService;
use App\Auth\Service\TrustedDeviceService;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Manages 2FA settings for authenticated users.
 * All endpoints require full authentication.
 */
#[Route('/api/v1/auth/2fa', name: 'api.auth.2fa.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Auth - 2FA Management', description: 'Manage 2FA settings including TOTP, recovery codes, and trusted devices')]
class TwoFactorController extends AbstractController
{
    use ApiResponseTrait;
    public function __construct(
        private readonly TotpService $totpService,
        private readonly RecoveryCodeService $recoveryCodeService,
        private readonly TrustedDeviceService $trustedDeviceService,
    ) {}

    #[Route('/status', name: 'status', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get 2FA status',
        description: 'Returns the current two-factor authentication status for the authenticated user'
    )]
    #[OA\Response(
        response: 200,
        description: '2FA status retrieved successfully',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'twoFactorEnabled', type: 'boolean'),
            new OA\Property(property: 'totpEnabled', type: 'boolean'),
            new OA\Property(property: 'recoveryCodesRemaining', type: 'integer'),
        ])
    )]
    public function status(#[CurrentUser] User $user): JsonResponse
    {
        return $this->successResponse([
            'twoFactorEnabled' => $user->isTwoFactorEnabled(),
            'totpEnabled' => $this->totpService->isEnabled($user),
            'recoveryCodesRemaining' => $this->recoveryCodeService->getRemainingCount($user),
        ]);
    }

    #[Route('/totp/setup', name: 'totp.setup', methods: ['POST'])]
    #[OA\Post(
        summary: 'Setup TOTP',
        description: 'Generates a new TOTP secret and returns QR code for authenticator app setup'
    )]
    #[OA\Response(
        response: 200,
        description: 'TOTP setup initiated',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'secret', type: 'string', description: 'TOTP secret key'),
            new OA\Property(property: 'qrCode', type: 'string', description: 'Base64 encoded QR code image'),
            new OA\Property(property: 'provisioningUri', type: 'string', description: 'URI for authenticator apps'),
        ])
    )]
    #[OA\Response(response: 400, description: 'TOTP already enabled or setup error')]
    public function setupTotp(#[CurrentUser] User $user): JsonResponse
    {
        try {
            $totpSecret = $this->totpService->generateSecret($user);
            $qrCode = $this->totpService->generateQrCode($totpSecret);
            $provisioningUri = $this->totpService->getProvisioningUri($totpSecret);

            return $this->successResponse([
                'secret' => $totpSecret->getSecret(),
                'qrCode' => $qrCode,
                'provisioningUri' => $provisioningUri,
            ]);
        } catch (\RuntimeException $e) {
            return $this->errorResponse(ApiErrorCode::BAD_REQUEST, $e->getMessage());
        }
    }

    #[Route('/totp/confirm', name: 'totp.confirm', methods: ['POST'])]
    #[OA\Post(
        summary: 'Confirm TOTP setup',
        description: 'Confirms TOTP setup by verifying a code from the authenticator app'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['code'],
            properties: [new OA\Property(property: 'code', type: 'string', description: '6-digit TOTP code')]
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'TOTP enabled successfully',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'recoveryCodes', type: 'array', items: new OA\Items(type: 'string')),
            new OA\Property(property: 'message', type: 'string'),
        ])
    )]
    #[OA\Response(response: 422, description: 'Invalid code')]
    public function confirmTotp(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? '';

        if (!$this->totpService->confirmSetup($user, $code)) {
            return $this->validationErrorResponse('Invalid code');
        }

        // Generate recovery codes
        $recoveryCodes = $this->recoveryCodeService->generateCodes($user);

        return $this->successResponse([
            'recoveryCodes' => $recoveryCodes,
            'message' => 'Two-factor authentication enabled. Save your recovery codes securely.',
        ]);
    }

    #[Route('/totp', name: 'totp.disable', methods: ['DELETE'])]
    #[OA\Delete(
        summary: 'Disable TOTP',
        description: 'Disables TOTP two-factor authentication (requires current TOTP code)'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['code'],
            properties: [new OA\Property(property: 'code', type: 'string', description: '6-digit TOTP code')]
        )
    )]
    #[OA\Response(response: 200, description: 'TOTP disabled successfully')]
    #[OA\Response(response: 422, description: 'Invalid code')]
    public function disableTotp(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? '';

        // Verify current TOTP code before disabling
        if (!$this->totpService->verifyUserCode($user, $code)) {
            return $this->validationErrorResponse('Invalid code');
        }

        $this->totpService->disable($user);

        // Revoke all trusted devices when 2FA is disabled
        $this->trustedDeviceService->revokeAllDevices($user);

        return $this->successResponse(['message' => 'Two-factor authentication disabled']);
    }

    #[Route('/recovery/status', name: 'recovery.status', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get recovery code status',
        description: 'Returns whether the user has recovery codes and how many remain'
    )]
    #[OA\Response(
        response: 200,
        description: 'Recovery code status',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'has_codes', type: 'boolean'),
            new OA\Property(property: 'remaining', type: 'integer'),
        ])
    )]
    public function recoveryStatus(#[CurrentUser] User $user): JsonResponse
    {
        $remaining = $this->recoveryCodeService->getRemainingCount($user);
        return $this->successResponse([
            'has_codes' => $remaining > 0,
            'remaining' => $remaining,
        ]);
    }

    #[Route('/recovery/generate', name: 'recovery.generate', methods: ['POST'])]
    #[OA\Post(
        summary: 'Generate recovery codes with password',
        description: 'Generates new recovery codes after verifying user password (invalidates previous codes)'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['password'],
            properties: [new OA\Property(property: 'password', type: 'string', description: 'User password')]
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Recovery codes generated',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'codes', type: 'array', items: new OA\Items(type: 'string')),
            new OA\Property(property: 'message', type: 'string'),
        ])
    )]
    #[OA\Response(response: 422, description: 'Invalid password')]
    public function generateRecoveryCodes(
        #[CurrentUser] User $user,
        Request $request,
        \Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface $passwordHasher
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $password = $data['password'] ?? '';

        if (!$passwordHasher->isPasswordValid($user, $password)) {
            return $this->validationErrorResponse('Invalid password');
        }

        $recoveryCodes = $this->recoveryCodeService->generateCodes($user);

        return $this->successResponse([
            'codes' => $recoveryCodes,
            'message' => 'Recovery codes generated. Save them securely.',
        ]);
    }

    #[Route('/recovery/regenerate', name: 'recovery.regenerate', methods: ['POST'])]
    #[OA\Post(
        summary: 'Regenerate recovery codes',
        description: 'Generates new recovery codes (invalidates previous codes, requires TOTP verification)'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['code'],
            properties: [new OA\Property(property: 'code', type: 'string', description: '6-digit TOTP code')]
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Recovery codes regenerated',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'recoveryCodes', type: 'array', items: new OA\Items(type: 'string')),
            new OA\Property(property: 'message', type: 'string'),
        ])
    )]
    #[OA\Response(response: 422, description: 'Invalid code')]
    public function regenerateRecoveryCodes(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? '';

        // Verify current TOTP code before regenerating
        if (!$this->totpService->verifyUserCode($user, $code)) {
            return $this->validationErrorResponse('Invalid code');
        }

        $recoveryCodes = $this->recoveryCodeService->generateCodes($user);

        return $this->successResponse([
            'recoveryCodes' => $recoveryCodes,
            'message' => 'New recovery codes generated. Previous codes are now invalid.',
        ]);
    }

    #[Route('/devices', name: 'devices.list', methods: ['GET'])]
    #[OA\Get(
        summary: 'List trusted devices',
        description: 'Returns a list of all trusted devices for the authenticated user'
    )]
    #[OA\Response(
        response: 200,
        description: 'List of trusted devices',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'devices', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'lastUsedAt', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'createdAt', type: 'string', format: 'date-time'),
                new OA\Property(property: 'expiresAt', type: 'string', format: 'date-time'),
            ])),
        ])
    )]
    public function listTrustedDevices(#[CurrentUser] User $user): JsonResponse
    {
        $devices = $this->trustedDeviceService->getActiveDevices($user);

        return $this->successResponse([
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
    #[OA\Delete(
        summary: 'Revoke trusted device',
        description: 'Revokes trust for a specific device'
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'Device trust revoked')]
    #[OA\Response(response: 404, description: 'Device not found')]
    public function revokeTrustedDevice(int $id, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->trustedDeviceService->revokeDevice($id, $user)) {
            return $this->notFoundResponse('Device not found');
        }

        return $this->successResponse(['message' => 'Device trust revoked']);
    }

    #[Route('/devices', name: 'devices.revoke_all', methods: ['DELETE'])]
    #[OA\Delete(
        summary: 'Revoke all trusted devices',
        description: 'Revokes trust for all devices associated with the authenticated user'
    )]
    #[OA\Response(response: 200, description: 'All device trusts revoked')]
    public function revokeAllTrustedDevices(#[CurrentUser] User $user): JsonResponse
    {
        $this->trustedDeviceService->revokeAllDevices($user);
        return $this->successResponse(['message' => 'All device trusts revoked']);
    }
}
