<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Alerts\Entity\SensorAlert;
use App\Shared\Notification\NotificationDispatcher;
use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\User\Entity\Notification;
use App\User\Entity\User;
use App\User\Repository\UserSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Service for dispatching notifications across multiple channels
 */
class NotificationDispatchService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerInterface $mailer,
        private readonly UserSettingsRepository $userSettingsRepository,
        private readonly LoggerInterface $logger,
        private readonly ?TelegramNotificationService $telegramService = null,
        private readonly ?NotificationDispatcher $notificationDispatcher = null,
    ) {}

    /**
     * Create and dispatch a notification for a sensor alert
     */
    public function dispatchAlertNotification(
        User $user,
        SensorAlert $alert,
        string $icon = 'fa fa-exclamation-circle',
        string $severity = 'warning',
        bool $isGlobal = false
    ): Notification {
        $notification = new Notification();
        $notification->setMessage($alert->getMessage());
        $notification->setCreatedAt(new \DateTimeImmutable());
        $notification->setIcon($icon);
        $notification->setRead(false);
        $notification->setGlobal($isGlobal);
        $notification->setSeverity($severity);
        $notification->setUser($user);

        $this->entityManager->persist($notification);
        $this->entityManager->flush();

        $this->dispatchToChannels($user, $notification, $alert);

        return $notification;
    }

    /**
     * Dispatch notification to configured channels based on user preferences
     */
    private function dispatchToChannels(User $user, Notification $notification, ?SensorAlert $alert = null): void
    {
        $settings = $user->getUserSettings();
        if (!$settings) {
            $this->logger->warning('User has no settings configured', ['userId' => $user->getId()]);
            return;
        }

        if ($settings->isNotifyAlertsByEmail()) {
            $this->sendEmailNotification($user, $notification, $alert);
        }

        if ($settings->isNotifyBySms()) {
            $this->sendSmsNotification($user, $notification);
        }

        if ($settings->isNotifyAlertsByPush()) {
            $this->sendPushNotification($user, $notification);
        }

        // Telegram notifications if configured
        if ($this->telegramService) {
            $this->sendTelegramNotification($user, $notification);
        }
    }

    private function sendEmailNotification(User $user, Notification $notification, ?SensorAlert $alert = null): void
    {
        try {
            $email = (new TemplatedEmail())
                ->from('calid@zmit.uk')
                ->to($user->getEmail())
                ->subject('Calid Alert: ' . $notification->getSeverity())
                ->htmlTemplate('email/alert_notification.html.twig')
                ->context([
                    'user' => $user,
                    'notification' => $notification,
                    'alert' => $alert,
                ]);

            $this->mailer->send($email);
        } catch (\Exception $e) {
            $this->logger->error('Failed to send email notification', [
                'userId' => $user->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

    private function sendSmsNotification(User $user, Notification $notification): void
    {
        if ($this->notificationDispatcher === null) {
            $this->logger->warning('Notification dispatcher unavailable for SMS', ['userId' => $user->getId()]);
            return;
        }

        $message = new NotificationMessage(
            subject: 'Calid Alert',
            body: $notification->getMessage() ?? '',
            severity: $notification->getSeverity() ?? 'warning',
            channels: ['sms'],
            category: 'alert',
            metadata: ['notification_id' => $notification->getId()],
        );

        $results = $this->notificationDispatcher->dispatch($message, NotificationRecipient::fromUser($user));
        $this->logger->info('SMS dispatch attempted', ['userId' => $user->getId(), 'resultCount' => count($results)]);
    }

    private function sendPushNotification(User $user, Notification $notification): void
    {
        if ($this->notificationDispatcher === null) {
            $this->logger->warning('Notification dispatcher unavailable for push', ['userId' => $user->getId()]);
            return;
        }

        $message = new NotificationMessage(
            subject: 'Calid Alert',
            body: $notification->getMessage() ?? '',
            severity: $notification->getSeverity() ?? 'warning',
            channels: ['push'],
            category: 'alert',
            metadata: ['notification_id' => $notification->getId()],
        );

        $results = $this->notificationDispatcher->dispatch($message, NotificationRecipient::fromUser($user));
        $this->logger->info('Push dispatch attempted', ['userId' => $user->getId(), 'resultCount' => count($results)]);
    }

    private function sendTelegramNotification(User $user, Notification $notification): void
    {
        try {
            $message = sprintf(
                "🚨 *%s Alert*\n\n%s",
                ucfirst($notification->getSeverity()),
                $notification->getMessage()
            );
            $this->telegramService->sendNotification($user, $message);
        } catch (\Exception $e) {
            $this->logger->error('Failed to send Telegram notification', [
                'userId' => $user->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }
}
