<?php

declare(strict_types=1);

namespace App\Auth\EventListener;

use App\Auth\Entity\UserTotpSecret;
use App\Auth\Repository\UserTotpSecretRepository;
use App\User\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;

/**
 * Adds 2FA status claims to JWT tokens.
 */
class JwtCreatedListener
{
    public function __construct(
        private readonly UserTotpSecretRepository $totpSecretRepository,
    ) {}

    public function onJWTCreated(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();
        
        if (!$user instanceof User) {
            return;
        }

        $payload = $event->getData();
        
        // Add 2FA status to JWT claims
        $payload['two_factor_enabled'] = $user->isTwoFactorEnabled();
        $payload['two_factor_verified'] = true; // Token only issued after 2FA verification
        
        $event->setData($payload);
    }
}
