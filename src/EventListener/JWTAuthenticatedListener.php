<?php

namespace App\EventListener;

use App\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class JWTAuthenticatedListener
{

    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    #[AsEventListener(event: 'lexik_jwt_authentication.on_authentication_success')]
    public function onLexikJwtAuthenticationOnAuthenticationSuccess(AuthenticationSuccessEvent $event): void
    {
        $user = $event->getUser();

        // Fetch latest attempt
        $latestAttempt = $this->entityManager->getRepository(LoginAttempt::class)
            ->findOneBy(['user' => $user], ['timestamp' => 'DESC']);

        // Check if it is verified
        if ($latestAttempt && !$latestAttempt->isVerified()) {
            $newData = [
                'status' => 'error',
                'message' => 'Your login attempt is under verification. Please check your email for approval.'
            ]; // TODO : Read this on front end, still returns 200

            $event->setData($newData);

            $event->stopPropagation();
        }
    }
}
