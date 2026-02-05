<?php

declare(strict_types=1);

namespace App\Shared\Notification\Channel;

use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\Shared\Notification\NotificationResult;

interface NotificationChannelInterface
{
    /**
     * Send a notification through this channel.
     */
    public function send(NotificationMessage $message, NotificationRecipient $recipient): NotificationResult;

    /**
     * Check if this channel can handle the given message.
     */
    public function supports(NotificationMessage $message): bool;

    /**
     * Get the unique channel name identifier.
     */
    public function getName(): string;

    /**
     * Check if the channel is currently enabled.
     */
    public function isEnabled(): bool;
}
