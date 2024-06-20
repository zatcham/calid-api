<?php

namespace App\EventListener;

use App\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;

final class LoginAttemptListener
{

    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager) {
        $this->entityManager = $entityManager;
    }

    #[AsEventListener(event: 'security.interactive_login')]
    public function onSecurityInteractiveLogin(InteractiveLoginEvent $event): void
    {
        $userAgent = $_SERVER['HTTP_USER_AGENT'];
        $ipAddress = $_SERVER['REMOTE_ADDR'];

        $loginAttempt = new LoginAttempt();
        $loginAttempt->setUserAgent($userAgent);
        $loginAttempt->setIpAddress($ipAddress);
        $loginAttempt->setUser($event->getAuthenticationToken()->getUser());
        $loginAttempt->setIpDetails($this->fetchIpDetails($ipAddress));
        $loginAttempt->setSuccessful(true);
        $loginAttempt->setTimestamp(new \DateTime());

        $this->entityManager->persist($loginAttempt);
        $this->entityManager->flush();
    }

    #[AsEventListener(event: 'Symfony\Component\Security\Http\Event\LoginFailureEvent')]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if ($event->getPassport()->getUser() === null) {
            return;
        }

        $userAgent = $_SERVER['HTTP_USER_AGENT'];
        $ipAddress = $_SERVER['REMOTE_ADDR'];

        $loginAttempt = new LoginAttempt();
        $loginAttempt->setUserAgent($userAgent);
        $loginAttempt->setIpAddress($ipAddress);
        $loginAttempt->setUser($event->getPassport()->getUser()); // Shows as incorrect parameter but works fine, TODO: Handle invalid email as currently returns uncaught exep
        $loginAttempt->setIpDetails($this->fetchIpDetails($ipAddress));
        $loginAttempt->setSuccessful(false);
        $loginAttempt->setTimestamp(new \DateTime());

        $this->entityManager->persist($loginAttempt);
        $this->entityManager->flush();
    }

    private function fetchIpDetails(string $ipAddress): array
    {
        if ($ipAddress === ':1' || $ipAddress === '127.0.0.1' || $ipAddress === '::1') {
            return ['location' => 'localhost'];
        }
        if (empty($ipAddress)) {
            return ['location' => 'unknown'];
        }

        $url = 'https://ipinfo.io/' . $ipAddress . '?token=' . $_ENV['IPINFO_API_KEY']; // TODO : Move to env
        $response = file_get_contents($url);
        return json_decode($response, true);
    }

    private function isSuspiciousAttempt(LoginAttempt $loginAttempt) : bool {

    }
}
