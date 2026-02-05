<?php

declare(strict_types=1);

namespace App\Shared\Notification;

/**
 * Data transfer object representing the result of sending a notification.
 */
final readonly class NotificationResult
{
    public function __construct(
        public bool $success,
        public string $channel,
        public ?string $messageId = null,
        public ?string $error = null,
        public array $metadata = [],
    ) {}

    /**
     * Create a successful result.
     */
    public static function success(string $channel, ?string $messageId = null, array $metadata = []): self
    {
        return new self(
            success: true,
            channel: $channel,
            messageId: $messageId,
            error: null,
            metadata: $metadata,
        );
    }

    /**
     * Create a failed result.
     */
    public static function failure(string $channel, string $error, array $metadata = []): self
    {
        return new self(
            success: false,
            channel: $channel,
            messageId: null,
            error: $error,
            metadata: $metadata,
        );
    }

    /**
     * Create a skipped result (recipient doesn't support channel).
     */
    public static function skipped(string $channel, string $reason): self
    {
        return new self(
            success: true,
            channel: $channel,
            messageId: null,
            error: null,
            metadata: ['skipped' => true, 'reason' => $reason],
        );
    }

    /**
     * Check if this result was skipped.
     */
    public function wasSkipped(): bool
    {
        return $this->metadata['skipped'] ?? false;
    }
}
