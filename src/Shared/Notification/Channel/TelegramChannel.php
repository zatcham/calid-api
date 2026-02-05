<?php

declare(strict_types=1);

namespace App\Shared\Notification\Channel;

use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\Shared\Notification\NotificationResult;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Telegram notification channel using Telegram Bot API.
 */
final class TelegramChannel implements NotificationChannelInterface
{
    private const TELEGRAM_API_URL = 'https://api.telegram.org/bot%s/sendMessage';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $botToken,
        private readonly bool $enabled = false,
    ) {}

    public function send(NotificationMessage $message, NotificationRecipient $recipient): NotificationResult
    {
        if (!$this->isEnabled()) {
            return NotificationResult::skipped($this->getName(), 'Channel is disabled');
        }

        if (!$recipient->canReceiveOn($this->getName())) {
            return NotificationResult::skipped($this->getName(), 'Recipient has no Telegram chat ID');
        }

        if (empty($this->botToken)) {
            return NotificationResult::skipped($this->getName(), 'Telegram bot token not configured');
        }

        try {
            $url = sprintf(self::TELEGRAM_API_URL, $this->botToken);
            $text = $this->formatTelegramMessage($message);

            $response = $this->httpClient->request('POST', $url, [
                'json' => [
                    'chat_id' => $recipient->telegramChatId,
                    'text' => $text,
                    'parse_mode' => 'Markdown',
                    'disable_web_page_preview' => true,
                ],
            ]);

            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);

            if ($statusCode === 200 && ($data['ok'] ?? false)) {
                return NotificationResult::success(
                    channel: $this->getName(),
                    messageId: (string) ($data['result']['message_id'] ?? ''),
                    metadata: [
                        'chat_id' => $recipient->telegramChatId,
                    ],
                );
            }

            return NotificationResult::failure(
                channel: $this->getName(),
                error: $data['description'] ?? 'Unknown Telegram error',
                metadata: [
                    'chat_id' => $recipient->telegramChatId,
                    'error_code' => $data['error_code'] ?? null,
                ],
            );
        } catch (TransportExceptionInterface $e) {
            return NotificationResult::failure(
                channel: $this->getName(),
                error: $e->getMessage(),
                metadata: ['chat_id' => $recipient->telegramChatId],
            );
        }
    }

    public function supports(NotificationMessage $message): bool
    {
        return $message->requestsChannel($this->getName());
    }

    public function getName(): string
    {
        return 'telegram';
    }

    public function isEnabled(): bool
    {
        return $this->enabled && !empty($this->botToken);
    }

    private function formatTelegramMessage(NotificationMessage $message): string
    {
        $emoji = $this->getSeverityEmoji($message->severity);
        $severityLabel = ucfirst($message->severity);

        $text = sprintf(
            "%s *%s*\n\n%s",
            $emoji,
            $severityLabel,
            $message->getRenderedBody()
        );

        // Add action URL if present in metadata
        if (isset($message->metadata['action_url'])) {
            $text .= sprintf("\n\n[View Details](%s)", $message->metadata['action_url']);
        }

        return $text;
    }

    private function getSeverityEmoji(string $severity): string
    {
        return match ($severity) {
            'critical' => '🔴',
            'error' => '❌',
            'warning' => '⚠️',
            'info' => 'ℹ️',
            default => '📢',
        };
    }
}
