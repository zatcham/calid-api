<?php

declare(strict_types=1);

namespace App\Shared\Notification;

/**
 * Async message for sending notifications via Symfony Messenger.
 * To use async dispatch, register this message in messenger.yaml:
 *
 * framework:
 *     messenger:
 *         routing:
 *             'App\Shared\Notification\SendNotificationMessage': async
 */
final readonly class SendNotificationMessage
{
    public function __construct(
        public NotificationMessage $message,
        public NotificationRecipient $recipient,
    ) {}
}
