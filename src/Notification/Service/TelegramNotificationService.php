<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\User\Entity\User;
use Symfony\Component\Notifier\Bridge\Telegram\TelegramOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;

class TelegramNotificationService
{
    public function __construct(private readonly ChatterInterface $chatter
    ) {
    }

    public function sendNotification(User $user, string $message): void
    {
        // Skip if user has no chat ID
        if (null === $user->getTelegramChatId()) {
            return;
        }

        $chatMessage = new ChatMessage($message);

        $telegramOptions = (new TelegramOptions())
            ->chatId($user->getTelegramChatId())
            ->parseMode('HTML');

        $chatMessage->options($telegramOptions);

        $this->chatter->send($chatMessage);

    }

}