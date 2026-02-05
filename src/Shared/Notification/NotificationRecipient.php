<?php

declare(strict_types=1);

namespace App\Shared\Notification;

use App\User\Entity\User;

/**
 * Data transfer object representing a notification recipient.
 */
final readonly class NotificationRecipient
{
    public function __construct(
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $telegramChatId = null,
        public ?string $webhookUrl = null,
        public ?string $pushToken = null,
        public ?int $userId = null,
        public array $preferences = [],
    ) {}

    /**
     * Create a recipient from a User entity.
     */
    public static function fromUser(User $user): self
    {
        $preferences = [];
        $settings = $user->getUserSettings();

        if ($settings) {
            $preferences = [
                'email' => $settings->isNotifyAlertsByEmail(),
                'sms' => $settings->isNotifyBySms(),
                'push' => $settings->isNotifyAlertsByPush(),
                'telegram' => $user->getTelegramChatId() !== null,
            ];
        }

        return new self(
            email: $user->getEmail(),
            phone: null, // Add phone field to User if needed
            telegramChatId: $user->getTelegramChatId(),
            webhookUrl: null,
            pushToken: null, // Add push token field to User if needed
            userId: $user->getId(),
            preferences: $preferences,
        );
    }

    /**
     * Check if recipient can receive notifications on a specific channel.
     */
    public function canReceiveOn(string $channel): bool
    {
        return match ($channel) {
            'email' => $this->email !== null,
            'sms' => $this->phone !== null,
            'telegram' => $this->telegramChatId !== null,
            'webhook' => $this->webhookUrl !== null,
            'push' => $this->pushToken !== null,
            'database' => $this->userId !== null,
            default => false,
        };
    }

    /**
     * Check if channel is enabled in preferences.
     */
    public function isChannelEnabled(string $channel): bool
    {
        if (empty($this->preferences)) {
            return true; // No preferences = all enabled
        }

        return $this->preferences[$channel] ?? false;
    }

    /**
     * Get notification preferences as NotificationPreferences object.
     */
    public function getNotificationPreferences(): NotificationPreferences
    {
        $enabledChannels = [];

        foreach ($this->preferences as $channel => $enabled) {
            if ($enabled) {
                $enabledChannels[] = $channel;
            }
        }

        // Always include database
        if (!in_array('database', $enabledChannels, true)) {
            $enabledChannels[] = 'database';
        }

        return new NotificationPreferences(
            enabledChannels: $enabledChannels,
        );
    }
}
