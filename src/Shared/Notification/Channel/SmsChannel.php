<?php

declare(strict_types=1);

namespace App\Shared\Notification\Channel;

use App\Shared\Notification\NotificationMessage;
use App\Shared\Notification\NotificationRecipient;
use App\Shared\Notification\NotificationResult;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * SMS notification channel using Twilio.
 */
final class SmsChannel implements NotificationChannelInterface
{
    private const TWILIO_API_URL = 'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $twilioSid,
        private readonly string $twilioToken,
        private readonly string $fromNumber,
        private readonly bool $enabled = false,
    ) {}

    public function send(NotificationMessage $message, NotificationRecipient $recipient): NotificationResult
    {
        if (!$this->isEnabled()) {
            return NotificationResult::skipped($this->getName(), 'Channel is disabled');
        }

        if (!$recipient->canReceiveOn($this->getName())) {
            return NotificationResult::skipped($this->getName(), 'Recipient has no phone number');
        }

        if (empty($this->twilioSid) || empty($this->twilioToken)) {
            return NotificationResult::skipped($this->getName(), 'Twilio credentials not configured');
        }

        try {
            $url = sprintf(self::TWILIO_API_URL, $this->twilioSid);

            // Truncate body to SMS limits (160 chars for single SMS)
            $body = $this->formatSmsBody($message);

            $response = $this->httpClient->request('POST', $url, [
                'auth_basic' => [$this->twilioSid, $this->twilioToken],
                'body' => [
                    'From' => $this->fromNumber,
                    'To' => $recipient->phone,
                    'Body' => $body,
                ],
            ]);

            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);

            if ($statusCode >= 200 && $statusCode < 300) {
                return NotificationResult::success(
                    channel: $this->getName(),
                    messageId: $data['sid'] ?? null,
                    metadata: [
                        'to' => $recipient->phone,
                        'status' => $data['status'] ?? 'queued',
                    ],
                );
            }

            return NotificationResult::failure(
                channel: $this->getName(),
                error: $data['message'] ?? 'Unknown Twilio error',
                metadata: [
                    'to' => $recipient->phone,
                    'status_code' => $statusCode,
                ],
            );
        } catch (TransportExceptionInterface $e) {
            return NotificationResult::failure(
                channel: $this->getName(),
                error: $e->getMessage(),
                metadata: ['to' => $recipient->phone],
            );
        }
    }

    public function supports(NotificationMessage $message): bool
    {
        return $message->requestsChannel($this->getName());
    }

    public function getName(): string
    {
        return 'sms';
    }

    public function isEnabled(): bool
    {
        return $this->enabled && !empty($this->twilioSid) && !empty($this->twilioToken);
    }

    private function formatSmsBody(NotificationMessage $message): string
    {
        $body = sprintf("[%s] %s", strtoupper($message->severity), $message->getRenderedBody());

        // Truncate to 160 chars for single SMS
        if (strlen($body) > 160) {
            $body = substr($body, 0, 157) . '...';
        }

        return $body;
    }
}
