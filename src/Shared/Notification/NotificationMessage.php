<?php

declare(strict_types=1);

namespace App\Shared\Notification;

/**
 * Data transfer object representing a notification message.
 */
final readonly class NotificationMessage
{
    public function __construct(
        public string $subject,
        public string $body,
        public string $template = 'default',
        public array $context = [],
        public string $severity = 'info',
        public array $channels = [],
        public ?string $category = null,
        public array $metadata = [],
    ) {}

    /**
     * Create a copy with modified properties.
     */
    public function with(
        ?string $subject = null,
        ?string $body = null,
        ?string $template = null,
        ?array $context = null,
        ?string $severity = null,
        ?array $channels = null,
        ?string $category = null,
        ?array $metadata = null,
    ): self {
        return new self(
            subject: $subject ?? $this->subject,
            body: $body ?? $this->body,
            template: $template ?? $this->template,
            context: $context ?? $this->context,
            severity: $severity ?? $this->severity,
            channels: $channels ?? $this->channels,
            category: $category ?? $this->category,
            metadata: $metadata ?? $this->metadata,
        );
    }

    /**
     * Check if specific channels are requested.
     */
    public function hasSpecificChannels(): bool
    {
        return !empty($this->channels);
    }

    /**
     * Check if a specific channel is requested.
     */
    public function requestsChannel(string $channelName): bool
    {
        return empty($this->channels) || in_array($channelName, $this->channels, true);
    }

    /**
     * Get the rendered body with context variables replaced.
     */
    public function getRenderedBody(): string
    {
        $body = $this->body;
        foreach ($this->context as $key => $value) {
            if (is_scalar($value)) {
                $body = str_replace('{' . $key . '}', (string) $value, $body);
            }
        }
        return $body;
    }
}
