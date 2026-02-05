<?php

declare(strict_types=1);

namespace App\Shared\Notification;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handles async notification dispatch via Symfony Messenger.
 */
#[AsMessageHandler]
final class SendNotificationHandler
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    public function __invoke(SendNotificationMessage $message): void
    {
        $this->dispatcher->dispatch($message->message, $message->recipient);
    }
}
