<?php

declare(strict_types=1);

namespace App\Shared\Notification\Channel;

use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\Shared\Notification\NotificationResult;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Web Push notification channel using Web Push API.
 * Requires push subscription token from the client.
 */
final class PushChannel implements NotificationChannelInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?string $vapidPublicKey = null,
        private readonly ?string $vapidPrivateKey = null,
        private readonly string $vapidSubject = 'mailto:noreply@calid.io',
        private readonly bool $enabled = false,
    ) {}

    public function send(NotificationMessage $message, NotificationRecipient $recipient): NotificationResult
    {
        if (!$this->isEnabled()) {
            return NotificationResult::skipped($this->getName(), 'Channel is disabled');
        }

        if (!$recipient->canReceiveOn($this->getName())) {
            return NotificationResult::skipped($this->getName(), 'Recipient has no push token');
        }

        if (empty($this->vapidPublicKey) || empty($this->vapidPrivateKey)) {
            return NotificationResult::skipped($this->getName(), 'VAPID keys not configured');
        }

        try {
            $pushSubscription = $this->decodePushToken($recipient->pushToken);
            if ($pushSubscription === null) {
                return NotificationResult::failure(
                    channel: $this->getName(),
                    error: 'Invalid push token format',
                    metadata: [],
                );
            }

            $payload = $this->buildPayload($message);
            $headers = $this->buildVapidHeaders($pushSubscription['endpoint']);

            $response = $this->httpClient->request('POST', $pushSubscription['endpoint'], [
                'headers' => $headers,
                'body' => $payload,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode === 201) {
                return NotificationResult::success(
                    channel: $this->getName(),
                    messageId: null,
                    metadata: ['endpoint' => $pushSubscription['endpoint']],
                );
            }

            if ($statusCode === 410) {
                return NotificationResult::failure(
                    channel: $this->getName(),
                    error: 'Push subscription expired or invalid',
                    metadata: ['status_code' => $statusCode, 'should_remove_token' => true],
                );
            }

            return NotificationResult::failure(
                channel: $this->getName(),
                error: sprintf('Push service returned status %d', $statusCode),
                metadata: ['status_code' => $statusCode],
            );
        } catch (TransportExceptionInterface $e) {
            return NotificationResult::failure(
                channel: $this->getName(),
                error: $e->getMessage(),
                metadata: [],
            );
        }
    }

    public function supports(NotificationMessage $message): bool
    {
        return $message->requestsChannel($this->getName());
    }

    public function getName(): string
    {
        return 'push';
    }

    public function isEnabled(): bool
    {
        return $this->enabled && $this->vapidPublicKey !== null && $this->vapidPrivateKey !== null;
    }

    private function decodePushToken(?string $token): ?array
    {
        if ($token === null) {
            return null;
        }

        try {
            $decoded = json_decode($token, true, 512, JSON_THROW_ON_ERROR);

            if (!isset($decoded['endpoint'])) {
                return null;
            }

            return $decoded;
        } catch (\JsonException) {
            return null;
        }
    }

    private function buildPayload(NotificationMessage $message): string
    {
        $payload = [
            'title' => $message->subject,
            'body' => $message->getRenderedBody(),
            'icon' => $message->metadata['icon'] ?? '/images/notification-icon.png',
            'badge' => $message->metadata['badge'] ?? '/images/notification-badge.png',
            'tag' => $message->category ?? 'notification',
            'data' => [
                'url' => $message->metadata['action_url'] ?? null,
                'severity' => $message->severity,
                'category' => $message->category,
            ],
        ];

        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    private function buildVapidHeaders(string $endpoint): array
    {
        // Basic VAPID headers - in production, use a proper Web Push library
        // like minishlink/web-push for full VAPID JWT generation
        return [
            'Content-Type' => 'application/json',
            'TTL' => '86400',
            'Urgency' => 'high',
        ];
    }
}
