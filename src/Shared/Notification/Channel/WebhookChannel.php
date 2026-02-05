<?php

declare(strict_types=1);

namespace App\Shared\Notification\Channel;

use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\Shared\Notification\NotificationResult;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Generic webhook notification channel.
 * Posts JSON payload to recipient's configured webhook URL.
 * Optionally signs requests with HMAC-SHA256.
 */
final class WebhookChannel implements NotificationChannelInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?string $signingSecret = null,
        private readonly bool $enabled = true,
    ) {}

    public function send(NotificationMessage $message, NotificationRecipient $recipient): NotificationResult
    {
        if (!$this->isEnabled()) {
            return NotificationResult::skipped($this->getName(), 'Channel is disabled');
        }

        if (!$recipient->canReceiveOn($this->getName())) {
            return NotificationResult::skipped($this->getName(), 'Recipient has no webhook URL');
        }

        try {
            $payload = $this->buildPayload($message, $recipient);
            $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR);
            $headers = $this->buildHeaders($payloadJson);

            $response = $this->httpClient->request('POST', $recipient->webhookUrl, [
                'headers' => $headers,
                'body' => $payloadJson,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode >= 200 && $statusCode < 300) {
                return NotificationResult::success(
                    channel: $this->getName(),
                    messageId: null,
                    metadata: [
                        'webhook_url' => $recipient->webhookUrl,
                        'status_code' => $statusCode,
                    ],
                );
            }

            return NotificationResult::failure(
                channel: $this->getName(),
                error: sprintf('Webhook returned status %d', $statusCode),
                metadata: [
                    'webhook_url' => $recipient->webhookUrl,
                    'status_code' => $statusCode,
                ],
            );
        } catch (TransportExceptionInterface $e) {
            return NotificationResult::failure(
                channel: $this->getName(),
                error: $e->getMessage(),
                metadata: ['webhook_url' => $recipient->webhookUrl],
            );
        } catch (\JsonException $e) {
            return NotificationResult::failure(
                channel: $this->getName(),
                error: 'Failed to encode payload: ' . $e->getMessage(),
                metadata: ['webhook_url' => $recipient->webhookUrl],
            );
        }
    }

    public function supports(NotificationMessage $message): bool
    {
        return $message->requestsChannel($this->getName());
    }

    public function getName(): string
    {
        return 'webhook';
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    private function buildPayload(NotificationMessage $message, NotificationRecipient $recipient): array
    {
        return [
            'event' => 'notification',
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'notification' => [
                'subject' => $message->subject,
                'body' => $message->getRenderedBody(),
                'severity' => $message->severity,
                'category' => $message->category,
                'template' => $message->template,
            ],
            'recipient' => [
                'user_id' => $recipient->userId,
            ],
            'metadata' => $message->metadata,
            'context' => $message->context,
        ];
    }

    private function buildHeaders(string $payload): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'Calid-Notification/1.0',
        ];

        if ($this->signingSecret !== null) {
            $timestamp = time();
            $signature = $this->generateSignature($payload, $timestamp);
            $headers['X-Webhook-Signature'] = $signature;
            $headers['X-Webhook-Timestamp'] = (string) $timestamp;
        }

        return $headers;
    }

    private function generateSignature(string $payload, int $timestamp): string
    {
        $signedPayload = sprintf('%d.%s', $timestamp, $payload);
        return 'sha256=' . hash_hmac('sha256', $signedPayload, $this->signingSecret);
    }
}
