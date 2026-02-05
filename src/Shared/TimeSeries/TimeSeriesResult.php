<?php

declare(strict_types=1);

namespace App\Shared\TimeSeries;

/**
 * Represents the result of a time series query.
 *
 * @implements \IteratorAggregate<int, array>
 */
class TimeSeriesResult implements \IteratorAggregate, \Countable
{
    /**
     * @param array<int, array> $records
     */
    public function __construct(private array $records)
    {
    }

    /**
     * Get all records.
     *
     * @return array<int, array>
     */
    public function getRecords(): array
    {
        return $this->records;
    }

    /**
     * Get the first record.
     */
    public function first(): ?array
    {
        return $this->records[0] ?? null;
    }

    /**
     * Get the last record.
     */
    public function last(): ?array
    {
        if (empty($this->records)) {
            return null;
        }
        return $this->records[array_key_last($this->records)];
    }

    /**
     * Extract all values of a specific field from records.
     *
     * @return array<int, mixed>
     */
    public function pluck(string $field): array
    {
        return array_map(
            fn(array $record) => $record[$field] ?? null,
            $this->records
        );
    }

    /**
     * Group records by a tag value.
     *
     * @return array<string, array<int, array>>
     */
    public function groupByTag(string $tag): array
    {
        $grouped = [];
        foreach ($this->records as $record) {
            $tagValue = $record[$tag] ?? '_unknown';
            $grouped[$tagValue][] = $record;
        }
        return $grouped;
    }

    /**
     * Convert to array representation.
     *
     * @return array<int, array>
     */
    public function toArray(): array
    {
        return $this->records;
    }

    /**
     * Check if the result is empty.
     */
    public function isEmpty(): bool
    {
        return empty($this->records);
    }

    /**
     * Get iterator for foreach loops.
     *
     * @return \ArrayIterator<int, array>
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->records);
    }

    /**
     * Count records.
     */
    public function count(): int
    {
        return count($this->records);
    }

    /**
     * Map over records with a callback.
     *
     * @return array<int, mixed>
     */
    public function map(callable $callback): array
    {
        return array_map($callback, $this->records);
    }

    /**
     * Filter records with a callback.
     */
    public function filter(callable $callback): self
    {
        return new self(array_values(array_filter($this->records, $callback)));
    }

    /**
     * Get a summary of the result (useful for debugging).
     */
    public function getSummary(): array
    {
        if (empty($this->records)) {
            return [
                'count' => 0,
                'fields' => [],
            ];
        }

        return [
            'count' => count($this->records),
            'fields' => array_keys($this->records[0]),
            'first_time' => $this->records[0]['_time'] ?? null,
            'last_time' => $this->last()['_time'] ?? null,
        ];
    }
}
