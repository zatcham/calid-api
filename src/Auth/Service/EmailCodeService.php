<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Entity\TwoFactorEmailCode;
use App\Auth\Repository\TwoFactorEmailCodeRepository;
use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

class EmailCodeService
{
    private const CODE_LENGTH = 6;
    private const CODE_EXPIRY_MINUTES = 10;
    private const RATE_LIMIT_SECONDS = 60;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TwoFactorEmailCodeRepository $emailCodeRepository,
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
    ) {}

    /**
     * Generate and send a 2FA email code.
     * @return bool True if code was sent, false if rate limited
     */
    public function sendCode(User $user): bool
    {
        // Check rate limit
        $latestCode = $this->emailCodeRepository->findLatestValidByUser($user);
        if ($latestCode) {
            $secondsSinceCreation = (new \DateTimeImmutable())->getTimestamp() - $latestCode->getCreatedAt()->getTimestamp();
            if ($secondsSinceCreation < self::RATE_LIMIT_SECONDS) {
                return false;
            }
        }

        // Invalidate existing codes
        $this->emailCodeRepository->invalidateAllByUser($user);

        // Generate new code
        $plainCode = $this->generateCode();

        $emailCode = new TwoFactorEmailCode();
        $emailCode->setUser($user);
        $emailCode->setCodeHash($this->hashCode($plainCode));
        $emailCode->setExpiresAt((new \DateTimeImmutable())->modify('+' . self::CODE_EXPIRY_MINUTES . ' minutes'));

        $this->entityManager->persist($emailCode);
        $this->entityManager->flush();

        // Send email
        $this->sendEmail($user, $plainCode);

        return true;
    }

    /**
     * Verify an email code.
     */
    public function verifyCode(User $user, string $code): bool
    {
        $emailCode = $this->emailCodeRepository->findLatestValidByUser($user);

        if (!$emailCode) {
            return false;
        }

        $normalizedCode = $this->normalizeCode($code);
        
        if (!hash_equals($emailCode->getCodeHash(), $this->hashCode($normalizedCode))) {
            return false;
        }

        $emailCode->setUsed(true);
        $this->entityManager->flush();

        return true;
    }

    private function generateCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= random_int(0, 9);
        }
        return $code;
    }

    private function normalizeCode(string $code): string
    {
        return preg_replace('/[^0-9]/', '', $code);
    }

    private function hashCode(string $code): string
    {
        return hash('sha256', $code);
    }

    private function sendEmail(User $user, string $code): void
    {
        $html = $this->twig->render('email/two_factor_code.html.twig', [
            'user' => $user,
            'code' => $code,
            'expiryMinutes' => self::CODE_EXPIRY_MINUTES,
        ]);

        $email = (new Email())
            ->to($user->getEmail())
            ->subject('Your verification code')
            ->html($html);

        $this->mailer->send($email);
    }
}
