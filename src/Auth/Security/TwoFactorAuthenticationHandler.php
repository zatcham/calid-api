<?php

declare(strict_types=1);

namespace App\Auth\Security;

use App\Auth\Service\TotpService;
use App\Auth\Service\TrustedDeviceService;
use App\User\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Intercepts successful JWT authentication to check if 2FA is required.
 */
class TwoFactorAuthenticationHandler
{
    public function __construct(
        private readonly TotpService $totpService,
        private readonly TrustedDeviceService $trustedDeviceService,
        private readonly RequestStack $requestStack,
    ) {}

    public function onAuthenticationSuccess(AuthenticationSuccessEvent $event): void
    {
        $user = $event->getUser();
        
        if (!$user instanceof User) {
            return;
        }

        // Check if 2FA is enabled for this user
        if (!$user->isTwoFactorEnabled()) {
            return;
        }

        $request = $this->requestStack->getCurrentRequest();
        
        // Check if device is trusted
        if ($request && $this->trustedDeviceService->isTrusted($user, $request)) {
            // Device is trusted, allow normal token issuance
            $data = $event->getData();
            $data['two_factor_complete'] = true;
            $event->setData($data);
            return;
        }

        // 2FA required - replace token response with challenge
        $challengeToken = bin2hex(random_bytes(32));
        
        // Store challenge in session
        if ($request) {
            $session = $request->getSession();
            $session->set('2fa_challenge_user_id', $user->getId());
            $session->set('2fa_challenge_token', $challengeToken);
            $session->set('2fa_challenge_expires', (new \DateTimeImmutable('+5 minutes'))->getTimestamp());
        }

        $event->setData([
            'two_factor_required' => true,
            'challenge_token' => $challengeToken,
            'methods' => [
                'totp' => $this->totpService->isEnabled($user),
                'email' => true,
                'recovery' => true,
            ],
        ]);
    }
}
