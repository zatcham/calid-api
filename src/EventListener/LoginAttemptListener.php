<?php

namespace App\EventListener;

use App\Entity\LoginAttempt;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;

final class LoginAttemptListener
{

    private EntityManagerInterface $entityManager;
    private MailerInterface $mailer;
    private Security $security;
    private UrlGeneratorInterface $urlGenerator;


    public function __construct(EntityManagerInterface $entityManager, MailerInterface $mailer, Security $security, UrlGeneratorInterface $urlGenerator) {
        $this->entityManager = $entityManager;
        $this->mailer = $mailer;
        $this->security = $security;
        $this->urlGenerator = $urlGenerator;
    }

    #[AsEventListener(event: 'lexik_jwt_authentication.on_authentication_success')]
    public function onLexikJwtAuthenticationOnAuthenticationSuccess(AuthenticationSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }

        $userAgent = $_SERVER['HTTP_USER_AGENT'];
        $ipAddress = $_SERVER['REMOTE_ADDR'];

        $loginAttempt = new LoginAttempt();
        $loginAttempt->setUserAgent($userAgent);
        $loginAttempt->setIpAddress($ipAddress);
        $loginAttempt->setUser($user);
        $loginAttempt->setIpDetails($this->fetchIpDetails($ipAddress));
        $loginAttempt->setSuccessful(true);
        $loginAttempt->setTimestamp(new \DateTime());
        $loginAttempt->setUniqueId($this->generateUniqueId());

        // Calculate the similarity score
        if ($ipAddress == '::1' || $ipAddress == '127.0.0.1') {
            $loginAttempt->setVerified(true);
            $similarityScore = 1;
        } else {
            $similarityScore = $this->calculateSimilarityScore($loginAttempt);
        }
        $loginAttempt->setSimilarityScore($similarityScore);

        // Check if it is suspicious first
        if ($this->isSuspiciousAttempt($similarityScore)) {
            $loginAttempt->setVerified(false);
            try {
                $this->sendApprovalEmail($loginAttempt);
            } catch (TransportExceptionInterface $e) {
                // TODO : Handle exeption
            }
            // Prevent automatic login
//            $this->security->logout(false);
            $newData = [
                'status' => 'error',
                'message' => 'Your login attempt is under verification. Please check your email for approval.'
            ]; // still returns 200, cant seem to override

            $event->setData($newData);

            $event->stopPropagation();
        } else {
            $loginAttempt->setVerified(true);
        }

        $this->entityManager->persist($loginAttempt);
        $this->entityManager->flush();
    }


    #[AsEventListener(event: 'Symfony\Component\Security\Http\Event\LoginFailureEvent')]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if ($event->getPassport() === null) {
            return; // Check if the passport is null, otherwise frontend has error when refreshing token
        }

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
        $loginAttempt->setUniqueId($this->generateUniqueId());

        // TODO : check suspicious on faliure too to notify user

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

        $url = 'https://ipinfo.io/' . $ipAddress . '?token=' . $_ENV['IPINFO_API_KEY'];
        $response = file_get_contents($url);
        return json_decode($response, true);
    }

    private function isSuspiciousAttempt(float $similarityScore) : bool {
        $threshold = 0.7; // similarity threshold
        return $similarityScore < $threshold; // If the similarity score is less than threshold, it is suspicious
    }

    private function isProxyOrVpn(string $ipAddress): bool
    {
        return false; // Placeholder
    }

    private function calculateSimilarity(LoginAttempt $newAttempt, LoginAttempt $previousAttempt): float
    {
        $score = 0; // base
        $totalWeight = 4; // Number of attrs to compare

        // Compare UAs
        if ($newAttempt->getUserAgent() === $previousAttempt->getUserAgent()) {
            $score += 1;
        }

        // Compare ips
        if ($newAttempt->getIpAddress() === $previousAttempt->getIpAddress()) {
            $score += 1;
        }

        // Compare location details
        $newDetails = $newAttempt->getIpDetails();
        $previousDetails = $previousAttempt->getIpDetails();

        if ($newDetails['city'] === $previousDetails['city']) {
            $score += 0.5;
        }
        if ($newDetails['region'] === $previousDetails['region']) {
            $score += 0.5;
        }
        if ($newDetails['country'] === $previousDetails['country']) {
            $score += 1;
        }

        // Compare ISP
        if ($newDetails['org'] === $previousDetails['org']) {
            $score += 1;
        }

        return $score;
    }

    private function calculateSimilarityScore(LoginAttempt $newAttempt): float
    {
        $score = 0; // base
        $totalWeight = 4; // Number of attrs to compare

        $user = $newAttempt->getUser();
        $previousAttempts = $user->getLoginAttempts();

        foreach ($previousAttempts as $attempt) {
            if ($attempt->getIpAddress() == '::1' || $attempt->getIpAddress() == '127.0.0.1') {
                continue;
            }
            if (!$attempt->isVerified()) {
                continue; // Don't compare with unverified attempts
            }
            $score = max($score, $this->calculateSimilarity($newAttempt, $attempt));
        }

        return $score / $totalWeight;
    }

    /**
     * @throws TransportExceptionInterface
     */
    private function sendApprovalEmail(LoginAttempt $loginAttempt): void
    {
        $user = $loginAttempt->getUser();
        $approvalUrl = $this->urlGenerator->generate('login_approval', [
            'id' => $loginAttempt->getUniqueId()
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        $email = (new Email()) // TODO : Change to templated email
            ->from('calid@zm-it.co.uk')
            ->to($user->getEmail())
            ->subject('Approve Your Login Attempt')
            ->text("Please approve your login attempt by clicking the following link: $approvalUrl");

        $this->mailer->send($email);
    }

    // Generate unqiue ID for link
    private function generateUniqueId() : String {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $length = 12;
        $randomId = '';
        for ($i = 0; $i < $length; $i++) {
            $randomId .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $randomId;
    }
}
