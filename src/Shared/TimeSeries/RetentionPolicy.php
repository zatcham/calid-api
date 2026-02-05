<?php

declare(strict_types=1);

namespace App\Shared\TimeSeries;

/**
 * Configuration for data retention and downsampling policies.
 */
class RetentionPolicy
{
    public function __construct(
        public readonly string $name,
        public readonly string $duration,                       // 30d, 1y, inf
        public readonly ?string $downsampleTo = null,           // When downsampling, keep in this bucket
        public readonly ?string $downsampleWindow = null,       // 1h
        public readonly ?string $downsampleAggregation = null,  // mean
    ) {
    }

    /**
     * Check if downsampling is configured.
     */
    public function hasDownsampling(): bool
    {
        return $this->downsampleTo !== null
            && $this->downsampleWindow !== null
            && $this->downsampleAggregation !== null;
    }

    /**
     * Parse duration string to seconds.
     */
    public function getDurationSeconds(): ?int
    {
        if ($this->duration === 'inf') {
            return null;
        }

        $multipliers = [
            's' => 1,
            'm' => 60,
            'h' => 3600,
            'd' => 86400,
            'w' => 604800,
            'mo' => 2592000,  // 30 days
            'y' => 31536000,  // 365 days
        ];

        if (preg_match('/^(\d+)(s|m|h|d|w|mo|y)$/', $this->duration, $matches)) {
            $value = (int) $matches[1];
            $unit = $matches[2];
            return $value * ($multipliers[$unit] ?? 1);
        }

        return null;
    }
}
