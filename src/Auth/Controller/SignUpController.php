<?php

declare(strict_types=1);

namespace App\Auth\Controller;

use App\User\Entity\User;
use App\User\Entity\UserSettings;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use OpenApi\Attributes as OA;
use App\Shared\RateLimit\RateLimit;

/**
 * Handles user registration.
 * All endpoints in this controller are PUBLIC (no authentication required).
 */
#[OA\Tag(name: 'Auth - Signup', description: 'Endpoints for user registration and email verification')]
class SignUpController extends AbstractController
{
    private const REPUTATION_THRESHOLD = 0.5;
    private const ADMIN_EMAIL = 'admin@zmit.uk';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * PUBLIC ENDPOINT: User registration - no authentication required.
     */
    #[Route('/api/v1/signup', name: 'api.signup', methods: ['POST'])]
    #[RateLimit(requests: 5, window: '15 minutes', key: 'signup')]
    #[OA\Post(description: 'Create a new user account')]
    public function signUp(Request $request, MailerInterface $mailer, VerifyEmailHelperInterface $emailHelper): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $constraints = new Assert\Collection([
            'email' => [new Assert\Email(['message' => 'Please enter a valid email address.']), new Assert\NotBlank()],
            'first_name' => [new Assert\NotBlank(['message' => 'Please enter a valid first name.']), new Assert\Length(['min' => 2])],
            'last_name' => [new Assert\NotBlank(['message' => 'Please enter a valid last name.']), new Assert\Length(['min' => 2])],
            'password' => [new Assert\NotBlank(),  new Assert\Length(['min' => 8, 'minMessage' => 'Password must be at least 8 characters long.']),
                new Assert\Regex([
                    'pattern' => '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/',
                    'message' => 'Password must be at least 8 characters long and contain at least 1 number, 1 uppercase letter, 1 lowercase letter, and 1 special character.',
                ]),
            ],
        ]);

        $errors = $this->validator->validate($data, $constraints);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return new JsonResponse([
                'message' => 'Validation failed',
                'errors' => $errorMessages,
            ], Response::HTTP_BAD_REQUEST);
        }

        $user = new User();
        $user->setEmail($data['email']);
        $user->setFirstName($data['first_name']);
        $user->setLastName($data['last_name']);
        $user->setPlan('basic');
        $user->setPassword($this->passwordHasher->hashPassword($user, $data['password']));
        $user->setRoles(['ROLE_USER']);
        $user->setUserSettings((new UserSettings())->setGetStartedShown(true)->setUnits('metric')->setDarkMode(false)->setNotifyAlertsByEmail(true)->setNotifyBySms(false)->setNotifyAlertsByPush(false));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Send verification email
        $signatureComponents = $emailHelper->generateSignature(
            '',
            $user->getId(),
            $user->getEmail(),
            ['id' => $user->getId()]
        );

        $email = (new TemplatedEmail())
            ->from('calid@zmit.uk')
            ->to($user->getEmail())
            ->subject('Please Verify Your Email Address')
            ->htmlTemplate('emails/verify_email.html.twig')
            ->context([
                'signedUrl' => $signatureComponents->getSignedUrl(),
                'expiresAt' => $signatureComponents->getExpiresAt(),
            ]);

        $mailer->send($email);

        // Check reputation and notify admin if low
        $ipAddress = $request->getClientIp() ?? 'unknown';
        $reputationScore = $this->calculateReputationScore($data['email'], $ipAddress);

        if ($reputationScore < self::REPUTATION_THRESHOLD) {
            $this->notifyAdminOfLowReputation($mailer, $user, $ipAddress, $reputationScore);
        }

        return new JsonResponse(['message' => 'User created. Please check your email to verify your account.'], Response::HTTP_CREATED);
    }

    #[Route('/verify/email', name: 'app.verify_email', methods: ['GET'])]
    public function verifyUser(Request $request): Response
    {
        $userId = $request->get('id');
        $user = $this->entityManager->getRepository(User::class)->find($userId);

        if (!$user) {
            return $this->render('registration/verification_error.html.twig', [
                'message' => 'User not found',
                'app_url' => $_ENV['VUE_APP_URL'] ?? '',
            ]);
        }

        $user->setVerified(true);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $this->render('registration/verification_success.html.twig', [
            'app_url' => $_ENV['VUE_APP_URL'] ?? '',
        ]);
    }

    /**
     * Calculate a simple reputation score for new signups
     * Returns a score between 0 and 1 (higher is better)
     */
    private function calculateReputationScore(string $email, string $ipAddress): float
    {
        $score = 1.0;

        // Check for disposable email domains
        $disposableDomains = [
            'tempmail.com', 'throwaway.email', '10minutemail.com', 'guerrillamail.com',
            'mailinator.com', 'yopmail.com', 'temp-mail.org', 'fakeinbox.com',
            'trashmail.com', 'getnada.com', 'maildrop.cc', 'sharklasers.com',
        ];

        $emailDomain = substr(strrchr($email, '@'), 1);
        if (in_array(strtolower($emailDomain), $disposableDomains)) {
            $score -= 0.5;
        }

        // Check for suspicious email patterns (long random strings)
        if (preg_match('/^[a-z0-9]{20,}@/', $email)) {
            $score -= 0.2;
        }

        // Check if IP is from a known VPN/proxy (simplified check)
        if ($this->isKnownVpnOrProxy($ipAddress)) {
            $score -= 0.3;
        }

        // Check for multiple recent signups from same IP
        $recentSignupsFromIp = $this->countRecentSignupsFromIp($ipAddress);
        if ($recentSignupsFromIp > 3) {
            $score -= 0.3;
        }

        return max(0.0, min(1.0, $score));
    }

    private function isKnownVpnOrProxy(string $ipAddress): bool
    {
        // Simplified implementation - in production, integrate with ip reputation service
        $this->logger->debug('VPN/Proxy check would run for IP', ['ip' => $ipAddress]);
        return false;
    }

    private function countRecentSignupsFromIp(string $ipAddress): int
    {
        // This would need tracking in the User entity or a separate table
        $this->logger->debug('Would count recent signups from IP', ['ip' => $ipAddress]);
        return 0;
    }

    private function notifyAdminOfLowReputation(MailerInterface $mailer, User $user, string $ipAddress, float $reputationScore): void
    {
        try {
            $email = (new TemplatedEmail())
                ->from('calid@zmit.uk')
                ->to(self::ADMIN_EMAIL)
                ->subject('Low Reputation Sign Up Alert')
                ->htmlTemplate('email/admin_low_reputation_signup.html.twig')
                ->context([
                    'userId' => $user->getId(),
                    'userEmail' => $user->getEmail(),
                    'userName' => $user->getFirstName() . ' ' . $user->getLastName(),
                    'ipAddress' => $ipAddress,
                    'reputationScore' => number_format($reputationScore, 2),
                    'signupTime' => new \DateTimeImmutable(),
                ]);

            $mailer->send($email);
        } catch (\Exception $e) {
            $this->logger->error('Failed to send low reputation admin notification', [
                'userId' => $user->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }
}
