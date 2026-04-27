<?php

declare(strict_types=1);

namespace App\Auth\Controller;

use App\Auth\Entity\TwoFactorAuditLog;
use App\Auth\Service\AuditLogService;
use App\Auth\Service\ChallengeStorageService;
use App\Auth\Service\EmailCodeService;
use App\Auth\Service\RecoveryCodeService;
use App\Auth\Service\TotpService;
use App\Auth\Service\TrustedDeviceService;
use App\Auth\Service\TwoFactorNotificationService;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\User\Entity\User;
use App\User\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Generator\RefreshTokenGeneratorInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;

/**
 * Handles 2FA challenge during login flow.
 * All endpoints in this controller are PUBLIC - they are part of the authentication flow
 * before the user is fully authenticated.
 */
#[Route('/api/v1/auth/2fa', name: 'api.auth.2fa.')]
#[OA\Tag(name: 'Auth - 2FA Challenge', description: 'Endpoints for two-factor authentication during login')]
class TwoFactorChallengeController extends AbstractController
{
    use ApiResponseTrait;
    public function __construct(
        private readonly TotpService $totpService,
        private readonly RecoveryCodeService $recoveryCodeService,
        private readonly EmailCodeService $emailCodeService,
        private readonly TrustedDeviceService $trustedDeviceService,
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly RefreshTokenGeneratorInterface $refreshTokenGenerator,
        private readonly RefreshTokenManagerInterface $refreshTokenManager,
        private readonly EntityManagerInterface $entityManager,
        private readonly ChallengeStorageService $challengeStorage,
        private readonly AuditLogService $auditLogService,
        private readonly TwoFactorNotificationService $notificationService,
        private readonly RateLimiterFactoryInterface $twoFactorVerifyLimiter,
        private readonly RateLimiterFactoryInterface $twoFactorEmailLimiter,
    ) {}

    /**
     * PUBLIC ENDPOINT: Authenticate user and check if 2FA is required.
     * Returns 2FA challenge token if 2FA is enabled, or JWT if not.
     */
    #[Route('/login', name: 'login', methods: ['POST'])]
    #[OA\Post(description: 'Authenticate user and initiate 2FA challenge if required')]
    public function login(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';

        $user = $this->userRepository->findOneBy(['email' => $email]);

        if (!$user || !$this->passwordHasher->isPasswordValid($user, $password)) {
            return $this->json(['error' => 'Invalid credentials'], Response::HTTP_UNAUTHORIZED);
        }

        // Check if 2FA is enabled
        if (!$user->isTwoFactorEnabled()) {
            return $this->issueTokens($user, $request);
        }

        // Check if device is trusted
        if ($this->trustedDeviceService->isTrusted($user, $request)) {
            return $this->issueTokens($user, $request);
        }

        // 2FA required - generate challenge token using cache storage
        $challengeToken = $this->challengeStorage->store2FAChallenge($user->getId());

        return $this->json([
            'twoFactorRequired' => true,
            'challengeToken' => $challengeToken,
            'methods' => [
                'totp' => $this->totpService->isEnabled($user),
                'email' => true,
                'recovery' => $this->recoveryCodeService->hasRecoveryCodes($user),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * PUBLIC ENDPOINT: Send 2FA code via email during login flow.
     */
    #[Route('/email/send', name: 'email.send', methods: ['POST'])]
    #[OA\Post(description: 'Send 2FA code to user email')]
    public function sendEmailCode(Request $request): JsonResponse
    {
        // Rate limiting
        $limiter = $this->twoFactorEmailLimiter->create($request->getClientIp());
        if (!$limiter->consume()->isAccepted()) {
            return $this->json(
                ['error' => 'Too many requests. Please try again later.'],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        $user = $this->validateChallenge($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        if (!$this->emailCodeService->sendCode($user)) {
            return $this->json(
                ['error' => 'Please wait before requesting another code'],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        $this->auditLogService->log($user, TwoFactorAuditLog::EVENT_EMAIL_CODE_SENT);

        return $this->successResponse(['message' => 'Code sent to your email']);
    }

    /**
     * PUBLIC ENDPOINT: Verify 2FA code and issue JWT tokens.
     */
    #[Route('/verify', name: 'verify', methods: ['POST'])]
    #[OA\Post(description: 'Verify 2FA code and complete authentication')]
    public function verify(Request $request): JsonResponse
    {
        // Rate limiting
        $limiter = $this->twoFactorVerifyLimiter->create($request->getClientIp());
        if (!$limiter->consume()->isAccepted()) {
            return $this->json(
                ['error' => 'Too many failed attempts. Please try again later.'],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        $user = $this->validateChallenge($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? '';
        $method = $data['method'] ?? 'totp'; // totp, email, recovery
        $trustDevice = $data['trustDevice'] ?? false;

        $verified = match ($method) {
            'totp' => $this->totpService->verifyUserCode($user, $code),
            'email' => $this->emailCodeService->verifyCode($user, $code),
            'recovery' => $this->recoveryCodeService->verifyCode($user, $code),
            default => false,
        };

        if (!$verified) {
            $eventType = match ($method) {
                'totp' => TwoFactorAuditLog::EVENT_TOTP_VERIFICATION_FAILED,
                'email' => TwoFactorAuditLog::EVENT_EMAIL_VERIFICATION_FAILED,
                default => TwoFactorAuditLog::EVENT_TOTP_VERIFICATION_FAILED,
            };
            $this->auditLogService->log($user, $eventType);
            return $this->unauthorizedResponse('Invalid code');
        }

        // Clear challenge from cache
        $challengeToken = $data['challengeToken'] ?? '';
        $this->challengeStorage->delete2FAChallenge($challengeToken);

        // Log success
        $eventType = match ($method) {
            'totp' => TwoFactorAuditLog::EVENT_TOTP_VERIFICATION_SUCCESS,
            'email' => TwoFactorAuditLog::EVENT_EMAIL_VERIFICATION_SUCCESS,
            'recovery' => TwoFactorAuditLog::EVENT_RECOVERY_CODE_USED,
            default => TwoFactorAuditLog::EVENT_TOTP_VERIFICATION_SUCCESS,
        };
        $this->auditLogService->log($user, $eventType);

        $response = $this->issueTokens($user, $request);

        // Trust device if requested
        if ($trustDevice) {
            $deviceToken = $this->trustedDeviceService->trustDevice($user, $request);
            $isSecure = $request->isSecure();
            $cookie = Cookie::create(TrustedDeviceService::COOKIE_NAME)
                ->withValue($deviceToken)
                ->withExpires($this->trustedDeviceService->getCookieExpiration())
                ->withSecure($isSecure)
                ->withHttpOnly(true)
                ->withSameSite($isSecure ? 'lax' : 'strict');
            
            $responseData = json_decode($response->getContent(), true);
            $response = new JsonResponse($responseData);
            $response->headers->setCookie($cookie);
            
            $this->auditLogService->log($user, TwoFactorAuditLog::EVENT_DEVICE_TRUSTED);
        }

        // Warn if recovery codes are low and notify
        if ($method === 'recovery') {
            $remaining = $this->recoveryCodeService->getRemainingCount($user);
            $responseData = json_decode($response->getContent(), true);
            $responseData['recoveryCodesRemaining'] = $remaining;
            if ($remaining <= 3) {
                $responseData['warning'] = 'You have only ' . $remaining . ' recovery codes remaining. Consider regenerating them.';
            }
            $response = new JsonResponse($responseData);
            
            $this->notificationService->notifyRecoveryCodeUsed($user, $remaining);
        }

        return $response;
    }

    private function validateChallenge(Request $request): User|JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $challengeToken = $data['challengeToken'] ?? '';

        if (!$challengeToken) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'No challenge token provided');
        }

        $challengeData = $this->challengeStorage->get2FAChallenge($challengeToken);

        if (!$challengeData) {
            return $this->unauthorizedResponse('Invalid or expired challenge');
        }

        $user = $this->userRepository->find($challengeData['user_id']);
        if (!$user) {
            $this->challengeStorage->delete2FAChallenge($challengeToken);
            return $this->errorResponse(ApiErrorCode::NOT_FOUND, 'User not found');
        }

        return $user;
    }

    private function issueTokens(User $user, Request $request): JsonResponse
    {
        $token = $this->jwtManager->create($user);
        
        $refreshToken = $this->refreshTokenGenerator->createForUserWithTtl(
            $user,
            (new \DateTime())->modify('+1 month')->getTimestamp()
        );
        $this->refreshTokenManager->save($refreshToken);

        return $this->successResponse(['token' => $token, 'refresh_token' => $refreshToken->getRefreshToken()], Response::HTTP_OK);
    }

}
