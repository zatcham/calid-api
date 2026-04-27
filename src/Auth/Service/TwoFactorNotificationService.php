<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\User\Entity\User;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

class TwoFactorNotificationService
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
    ) {}

    public function notifyTwoFactorEnabled(User $user): void
    {
        $this->sendNotification(
            $user,
            'Two-Factor Authentication Enabled',
            'two_factor_enabled'
        );
    }

    public function notifyTwoFactorDisabled(User $user): void
    {
        $this->sendNotification(
            $user,
            '⚠️ Two-Factor Authentication Disabled',
            'two_factor_disabled'
        );
    }

    public function notifyRecoveryCodeUsed(User $user, int $remainingCodes): void
    {
        $this->sendNotification(
            $user,
            'Recovery Code Used',
            'recovery_code_used',
            ['remainingCodes' => $remainingCodes]
        );
    }

    public function notifyNewDeviceTrusted(User $user, string $deviceName): void
    {
        $this->sendNotification(
            $user,
            'New Device Trusted',
            'device_trusted',
            ['deviceName' => $deviceName]
        );
    }

    public function notifyPasskeyAdded(User $user, string $passkeyName): void
    {
        $this->sendNotification(
            $user,
            'New Passkey Added',
            'passkey_added',
            ['passkeyName' => $passkeyName]
        );
    }

    public function notifyPasskeyRemoved(User $user, string $passkeyName): void
    {
        $this->sendNotification(
            $user,
            'Passkey Removed',
            'passkey_removed',
            ['passkeyName' => $passkeyName]
        );
    }

    private function sendNotification(User $user, string $subject, string $template, array $context = []): void
    {
        $context['user'] = $user;
        
        $html = $this->twig->render("email/2fa/{$template}.html.twig", $context);

        $email = (new Email())
            ->to($user->getEmail())
            ->subject($subject)
            ->html($html);

        $this->mailer->send($email);
    }
}
