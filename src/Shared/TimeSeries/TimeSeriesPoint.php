<?php

declare(strict_types=1);

namespace App\Shared\TimeSeries;

/**
 * Represents a single data point in a time series database.
 */
class TimeSeriesPoint
{
    public function __construct(
        public readonly string $measurement,
        public readonly array $tags,       // ['sensor_id' => '123', 'data_type' => 'temperature']
        public readonly array $fields,     // ['value' => 23.5]
        public readonly ?\DateTimeInterface $timestamp = null,
    ) {
    }

    /**
     * Convert to array representation for storage.
     */
    public function toArray(): array
    {
        return [
            'measurement' => $this->measurement,
            'tags' => $this->tags,
            'fields' => $this->fields,
            'time' => $this->timestamp?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Create a point from an array.
     */
    public static function fromArray(array $data): self
    {
        $timestamp = null;
        if (isset($data['time']) || isset($data['_time'])) {
            $timeValue = $data['time'] ?? $data['_time'];
            $timestamp = $timeValue instanceof \DateTimeInterface
                ? $timeValue
                : new \DateTimeImmutable($timeValue);
        }

        return new self(
            measurement: $data['measurement'] ?? $data['_measurement'] ?? '',
            tags: $data['tags'] ?? [],
            fields: $data['fields'] ?? [],
            timestamp: $timestamp,
        );
    }
}
