<?php

declare(strict_types=1);

namespace App\Shared\Notification;

/**
 * User notification preferences configuration.
 */
final class NotificationPreferences
{
    public function __construct(
        public array $enabledChannels = ['email', 'database'],
        public array $categoryPreferences = [],
        public bool $doNotDisturb = false,
        public ?string $quietHoursStart = null,
        public ?string $quietHoursEnd = null,
        public string $timezone = 'UTC',
    ) {}

    /**
     * Check if notifications should be sent to a specific channel for a category.
     */
    public function shouldSendTo(string $channel, ?string $category = null): bool
    {
        if ($this->doNotDisturb) {
            return false;
        }

        if ($this->isQuietTime()) {
            return false;
        }

        // Check category-specific preferences
        if ($category !== null && isset($this->categoryPreferences[$category])) {
            return in_array($channel, $this->categoryPreferences[$category], true);
        }

        // Fall back to general channel preferences
        return in_array($channel, $this->enabledChannels, true);
    }

    /**
     * Check if current time is within quiet hours.
     */
    public function isQuietTime(): bool
    {
        if ($this->quietHoursStart === null || $this->quietHoursEnd === null) {
            return false;
        }

        try {
            $timezone = new \DateTimeZone($this->timezone);
            $now = new \DateTimeImmutable('now', $timezone);
            $currentTime = $now->format('H:i');

            $start = $this->quietHoursStart;
            $end = $this->quietHoursEnd;

            // Handle overnight quiet hours (e.g., 22:00 to 08:00)
            if ($start > $end) {
                return $currentTime >= $start || $currentTime < $end;
            }

            return $currentTime >= $start && $currentTime < $end;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Get channels enabled for a specific category.
     */
    public function getChannelsForCategory(?string $category): array
    {
        if ($category !== null && isset($this->categoryPreferences[$category])) {
            return $this->categoryPreferences[$category];
        }

        return $this->enabledChannels;
    }

    /**
     * Enable a channel.
     */
    public function enableChannel(string $channel): self
    {
        if (!in_array($channel, $this->enabledChannels, true)) {
            $this->enabledChannels[] = $channel;
        }

        return $this;
    }

    /**
     * Disable a channel.
     */
    public function disableChannel(string $channel): self
    {
        $this->enabledChannels = array_values(
            array_filter($this->enabledChannels, fn($c) => $c !== $channel)
        );

        return $this;
    }

    /**
     * Set preferences for a specific category.
     */
    public function setCategoryPreferences(string $category, array $channels): self
    {
        $this->categoryPreferences[$category] = $channels;

        return $this;
    }

    /**
     * Create from array (e.g., from JSON storage).
     */
    public static function fromArray(array $data): self
    {
        return new self(
            enabledChannels: $data['enabledChannels'] ?? ['email', 'database'],
            categoryPreferences: $data['categoryPreferences'] ?? [],
            doNotDisturb: $data['doNotDisturb'] ?? false,
            quietHoursStart: $data['quietHoursStart'] ?? null,
            quietHoursEnd: $data['quietHoursEnd'] ?? null,
            timezone: $data['timezone'] ?? 'UTC',
        );
    }

    /**
     * Convert to array for storage.
     */
    public function toArray(): array
    {
        return [
            'enabledChannels' => $this->enabledChannels,
            'categoryPreferences' => $this->categoryPreferences,
            'doNotDisturb' => $this->doNotDisturb,
            'quietHoursStart' => $this->quietHoursStart,
            'quietHoursEnd' => $this->quietHoursEnd,
            'timezone' => $this->timezone,
        ];
    }
}
