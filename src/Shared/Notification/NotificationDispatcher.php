<?php

declare(strict_types=1);

namespace App\Shared\Notification;

use App\Shared\Notification\Channel\NotificationChannelInterface;
use App\User\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Main notification dispatcher that routes messages to configured channels.
 *
 * Register channels as tagged services in config/services.yaml:
 *
 * services:
 *     App\Shared\Notification\Channel\EmailChannel:
 *         arguments:
 *             $fromAddress: '%env(NOTIFICATION_FROM_EMAIL)%'
 *             $fromName: 'Calid Notifications'
 *         tags: ['app.notification_channel']
 *
 *     App\Shared\Notification\Channel\SmsChannel:
 *         arguments:
 *             $twilioSid: '%env(TWILIO_SID)%'
 *             $twilioToken: '%env(TWILIO_TOKEN)%'
 *             $fromNumber: '%env(TWILIO_FROM_NUMBER)%'
 *             $enabled: '%env(bool:TWILIO_ENABLED)%'
 *         tags: ['app.notification_channel']
 *
 *     App\Shared\Notification\Channel\TelegramChannel:
 *         arguments:
 *             $botToken: '%env(TELEGRAM_BOT_TOKEN)%'
 *             $enabled: '%env(bool:TELEGRAM_ENABLED)%'
 *         tags: ['app.notification_channel']
 *
 *     App\Shared\Notification\Channel\WebhookChannel:
 *         arguments:
 *             $signingSecret: '%env(WEBHOOK_SIGNING_SECRET)%'
 *         tags: ['app.notification_channel']
 *
 *     App\Shared\Notification\Channel\PushChannel:
 *         arguments:
 *             $vapidPublicKey: '%env(VAPID_PUBLIC_KEY)%'
 *             $vapidPrivateKey: '%env(VAPID_PRIVATE_KEY)%'
 *             $enabled: '%env(bool:PUSH_ENABLED)%'
 *         tags: ['app.notification_channel']
 *
 *     App\Shared\Notification\Channel\DatabaseChannel:
 *         tags: ['app.notification_channel']
 *
 *     App\Shared\Notification\NotificationDispatcher:
 *         arguments:
 *             $channels: !tagged_iterator app.notification_channel
 */
final class NotificationDispatcher
{
    /** @param iterable<NotificationChannelInterface> $channels */
    public function __construct(
        private readonly iterable $channels,
        private readonly LoggerInterface $logger,
        private readonly ?MessageBusInterface $messageBus = null,
    ) {}

    /**
     * Dispatch a notification to all applicable channels.
     *
     * @return NotificationResult[]
     */
    public function dispatch(NotificationMessage $message, NotificationRecipient $recipient): array
    {
        $results = [];
        $preferences = $recipient->getNotificationPreferences();

        foreach ($this->channels as $channel) {
            $channelName = $channel->getName();

            // Skip if channel is disabled
            if (!$channel->isEnabled()) {
                $this->logger->debug('Skipping disabled channel', ['channel' => $channelName]);
                continue;
            }

            // Skip if channel doesn't support this message
            if (!$channel->supports($message)) {
                continue;
            }

            // Skip if recipient can't receive on this channel
            if (!$recipient->canReceiveOn($channelName)) {
                $results[] = NotificationResult::skipped(
                    $channelName,
                    'Recipient cannot receive on this channel'
                );
                continue;
            }

            // Skip if user preferences don't allow this channel for this category
            if (!$preferences->shouldSendTo($channelName, $message->category)) {
                $results[] = NotificationResult::skipped(
                    $channelName,
                    'Channel disabled by user preferences'
                );
                continue;
            }

            try {
                $result = $channel->send($message, $recipient);
                $results[] = $result;

                if ($result->success) {
                    $this->logger->info('Notification sent', [
                        'channel' => $channelName,
                        'message_id' => $result->messageId,
                    ]);
                } else {
                    $this->logger->error('Notification failed', [
                        'channel' => $channelName,
                        'error' => $result->error,
                    ]);
                }
            } catch (\Throwable $e) {
                $this->logger->error('Channel threw exception', [
                    'channel' => $channelName,
                    'error' => $e->getMessage(),
                ]);

                $results[] = NotificationResult::failure(
                    $channelName,
                    $e->getMessage()
                );
            }
        }

        return $results;
    }

    /**
     * Dispatch a notification asynchronously via message bus.
     */
    public function dispatchAsync(NotificationMessage $message, NotificationRecipient $recipient): void
    {
        if ($this->messageBus === null) {
            $this->logger->warning('Async dispatch requested but no message bus configured, falling back to sync');
            $this->dispatch($message, $recipient);
            return;
        }

        $this->messageBus->dispatch(new SendNotificationMessage($message, $recipient));
    }

    /**
     * Dispatch a notification to a User entity.
     *
     * @return NotificationResult[]
     */
    public function dispatchToUser(NotificationMessage $message, User $user): array
    {
        return $this->dispatch($message, NotificationRecipient::fromUser($user));
    }

    /**
     * Dispatch a notification to multiple recipients.
     *
     * @param NotificationRecipient[] $recipients
     * @return array<int, NotificationResult[]>
     */
    public function dispatchBulk(NotificationMessage $message, array $recipients): array
    {
        $allResults = [];

        foreach ($recipients as $index => $recipient) {
            $allResults[$index] = $this->dispatch($message, $recipient);
        }

        return $allResults;
    }

    /**
     * Dispatch to multiple users.
     *
     * @param User[] $users
     * @return array<int, NotificationResult[]>
     */
    public function dispatchToUsers(NotificationMessage $message, array $users): array
    {
        $recipients = array_map(
            fn(User $user) => NotificationRecipient::fromUser($user),
            $users
        );

        return $this->dispatchBulk($message, $recipients);
    }

    /**
     * Get all available channel names.
     *
     * @return string[]
     */
    public function getAvailableChannels(): array
    {
        $channels = [];

        foreach ($this->channels as $channel) {
            $channels[] = $channel->getName();
        }

        return $channels;
    }

    /**
     * Get only enabled channel names.
     *
     * @return string[]
     */
    public function getEnabledChannels(): array
    {
        $channels = [];

        foreach ($this->channels as $channel) {
            if ($channel->isEnabled()) {
                $channels[] = $channel->getName();
            }
        }

        return $channels;
    }
}
