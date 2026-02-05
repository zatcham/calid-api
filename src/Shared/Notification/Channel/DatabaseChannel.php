<?php

declare(strict_types=1);

namespace App\Shared\Notification\Channel;

use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\Shared\Notification\NotificationResult;
use App\User\Entity\Notification;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Database notification channel.
 * Stores notifications in the database using the existing Notification entity.
 * Always enabled for persistence.
 */
final class DatabaseChannel implements NotificationChannelInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function send(NotificationMessage $message, NotificationRecipient $recipient): NotificationResult
    {
        if (!$recipient->canReceiveOn($this->getName())) {
            return NotificationResult::skipped($this->getName(), 'Recipient has no user ID');
        }

        try {
            $userRepository = $this->entityManager->getRepository(\App\User\Entity\User::class);
            $user = $userRepository->find($recipient->userId);

            if ($user === null) {
                return NotificationResult::failure(
                    channel: $this->getName(),
                    error: 'User not found',
                    metadata: ['user_id' => $recipient->userId],
                );
            }

            $notification = new Notification();
            $notification->setMessage($this->formatMessage($message));
            $notification->setCreatedAt(new \DateTimeImmutable());
            $notification->setIcon($this->getIconForSeverity($message->severity));
            $notification->setRead(false);
            $notification->setGlobal(false);
            $notification->setSeverity($message->severity);
            $notification->setUser($user);

            $this->entityManager->persist($notification);
            $this->entityManager->flush();

            return NotificationResult::success(
                channel: $this->getName(),
                messageId: (string) $notification->getId(),
                metadata: [
                    'user_id' => $recipient->userId,
                    'notification_id' => $notification->getId(),
                ],
            );
        } catch (\Exception $e) {
            return NotificationResult::failure(
                channel: $this->getName(),
                error: $e->getMessage(),
                metadata: ['user_id' => $recipient->userId],
            );
        }
    }

    public function supports(NotificationMessage $message): bool
    {
        return $message->requestsChannel($this->getName());
    }

    public function getName(): string
    {
        return 'database';
    }

    public function isEnabled(): bool
    {
        return true; // Always enabled for persistence
    }

    private function formatMessage(NotificationMessage $message): string
    {
        $body = $message->getRenderedBody();

        // Truncate to fit database column (255 chars)
        if (strlen($body) > 255) {
            $body = substr($body, 0, 252) . '...';
        }

        return $body;
    }

    private function getIconForSeverity(string $severity): string
    {
        return match ($severity) {
            'critical' => 'fa fa-times-circle text-danger',
            'error' => 'fa fa-exclamation-circle text-danger',
            'warning' => 'fa fa-exclamation-triangle text-warning',
            'info' => 'fa fa-info-circle text-info',
            default => 'fa fa-bell',
        };
    }
}
