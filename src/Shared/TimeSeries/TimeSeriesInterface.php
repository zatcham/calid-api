<?php

declare(strict_types=1);

namespace App\Shared\TimeSeries;

/**
 * Interface for time series database operations.
 */
interface TimeSeriesInterface
{
    /**
     * Write a single data point.
     */
    public function write(TimeSeriesPoint $point): void;

    /**
     * Write multiple data points in batch.
     *
     * @param TimeSeriesPoint[] $points
     */
    public function writeBatch(array $points): void;

    /**
     * Execute a query and return results.
     */
    public function query(TimeSeriesQuery $query): TimeSeriesResult;

    /**
     * Get the most recent value for a measurement with specific tags.
     */
    public function getLastValue(string $measurement, array $tags): ?TimeSeriesPoint;

    /**
     * Delete data by tag value.
     */
    public function deleteByTag(string $measurement, string $tagKey, string $tagValue): void;
}
