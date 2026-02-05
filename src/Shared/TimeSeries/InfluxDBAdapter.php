<?php

declare(strict_types=1);

namespace App\Shared\TimeSeries;

use InfluxDB2\Client;
use InfluxDB2\Point;
use InfluxDB2\WriteType;
use Psr\Http\Client\ClientInterface;

/**
 * InfluxDB implementation of the time series interface.
 */
class InfluxDBAdapter implements TimeSeriesInterface
{
    private Client $client;

    public function __construct(
        private readonly string $url,
        private readonly string $token,
        private readonly string $bucket,
        private readonly string $org,
        ?ClientInterface $httpClient = null,
    ) {
        $options = [
            'url' => $this->url,
            'token' => $this->token,
            'bucket' => $this->bucket,
            'org' => $this->org,
            'precision' => 'ns',
        ];

        if ($httpClient !== null) {
            $options['httpClient'] = $httpClient;
        }

        $this->client = new Client($options);
    }

    /**
     * Write a single data point.
     */
    public function write(TimeSeriesPoint $point): void
    {
        $this->writeBatch([$point]);
    }

    /**
     * Write multiple data points in batch.
     *
     * @param TimeSeriesPoint[] $points
     */
    public function writeBatch(array $points): void
    {
        $writeApi = $this->client->createWriteApi();

        $influxPoints = array_map(
            fn(TimeSeriesPoint $point) => $this->toInfluxPoint($point),
            $points
        );

        $writeApi->write($influxPoints, 'ns', $this->bucket, $this->org);
        $writeApi->close();
    }

    /**
     * Execute a query and return results.
     */
    public function query(TimeSeriesQuery $query): TimeSeriesResult
    {
        $fluxQuery = $this->buildFluxQuery($query);
        $queryApi = $this->client->createQueryApi();
        $tables = $queryApi->query($fluxQuery, $this->org);

        return $this->parseResponse($tables);
    }

    /**
     * Get the most recent value for a measurement with specific tags.
     */
    public function getLastValue(string $measurement, array $tags): ?TimeSeriesPoint
    {
        $query = TimeSeriesQuery::from($measurement)
            ->range(new \DateTimeImmutable('-7 days'), new \DateTimeImmutable());

        foreach ($tags as $key => $value) {
            $query->whereTag($key, $value);
        }

        $fluxQuery = $this->buildFluxQuery($query) . ' |> last()';
        $queryApi = $this->client->createQueryApi();
        $tables = $queryApi->query($fluxQuery, $this->org);

        $result = $this->parseResponse($tables);

        if ($result->isEmpty()) {
            return null;
        }

        $record = $result->first();
        return $this->recordToPoint($record, $measurement);
    }

    /**
     * Delete data by tag value.
     */
    public function deleteByTag(string $measurement, string $tagKey, string $tagValue): void
    {
        $deleteApi = $this->client->createDeleteApi();

        $predicate = sprintf(
            '_measurement="%s" AND %s="%s"',
            $measurement,
            $tagKey,
            $tagValue
        );

        $deleteApi->delete(
            new \DateTime('-100y'),
            new \DateTime('+1y'),
            $predicate,
            $this->bucket,
            $this->org
        );
    }

    /**
     * Convert TimeSeriesQuery to Flux query string.
     */
    private function buildFluxQuery(TimeSeriesQuery $query): string
    {
        $parts = [];

        // Base query with range
        $start = $query->getStart()->format(\DateTimeInterface::RFC3339);
        $stop = $query->getStop()->format(\DateTimeInterface::RFC3339);

        $parts[] = sprintf(
            'from(bucket: "%s") |> range(start: %s, stop: %s)',
            $this->bucket,
            $start,
            $stop
        );

        // Measurement filter
        $parts[] = sprintf(
            'filter(fn: (r) => r._measurement == "%s")',
            $this->escapeFluxString($query->getMeasurement())
        );

        // Tag filters
        foreach ($query->getTagFilters() as $filter) {
            if ($filter['type'] === 'equals') {
                $parts[] = sprintf(
                    'filter(fn: (r) => r.%s == "%s")',
                    $filter['tag'],
                    $this->escapeFluxString($filter['value'])
                );
            } elseif ($filter['type'] === 'in') {
                $values = array_map(
                    fn($v) => sprintf('"%s"', $this->escapeFluxString($v)),
                    $filter['values']
                );
                $parts[] = sprintf(
                    'filter(fn: (r) => contains(value: r.%s, set: [%s]))',
                    $filter['tag'],
                    implode(', ', $values)
                );
            }
        }

        // Field filters
        foreach ($query->getFieldFilters() as $filter) {
            $value = is_string($filter['value'])
                ? sprintf('"%s"', $this->escapeFluxString($filter['value']))
                : $filter['value'];

            $parts[] = sprintf(
                'filter(fn: (r) => r._value %s %s)',
                $filter['operator'],
                $value
            );
        }

        // Downsampling
        if ($query->getDownsampleWindow() !== null) {
            $parts[] = sprintf(
                'aggregateWindow(every: %s, fn: %s, createEmpty: false)',
                $query->getDownsampleWindow(),
                $query->getDownsampleFn() ?? 'mean'
            );
        }

        // Aggregation
        if ($query->getAggregation() !== null && $query->getAggregationWindow() !== null) {
            $parts[] = sprintf(
                'aggregateWindow(every: %s, fn: %s, createEmpty: false)',
                $query->getAggregationWindow(),
                $query->getAggregation()
            );
        }

        // Group by
        if ($query->getGroupBy() !== null) {
            $parts[] = sprintf('group(columns: ["%s"])', $query->getGroupBy());
        }

        // Sort
        if ($query->isDescending()) {
            $parts[] = 'sort(columns: ["_time"], desc: true)';
        }

        // Limit
        if ($query->getLimit() !== null) {
            $parts[] = sprintf('limit(n: %d)', $query->getLimit());
        }

        return implode(' |> ', $parts);
    }

    /**
     * Parse InfluxDB response to TimeSeriesResult.
     */
    private function parseResponse(array $tables): TimeSeriesResult
    {
        $records = [];

        foreach ($tables as $table) {
            foreach ($table->records as $record) {
                $records[] = $record->values;
            }
        }

        return new TimeSeriesResult($records);
    }

    /**
     * Convert TimeSeriesPoint to InfluxDB Point.
     */
    private function toInfluxPoint(TimeSeriesPoint $point): Point
    {
        $influxPoint = new Point($point->measurement);

        foreach ($point->tags as $key => $value) {
            $influxPoint->addTag($key, (string) $value);
        }

        foreach ($point->fields as $key => $value) {
            $influxPoint->addField($key, $value);
        }

        if ($point->timestamp !== null) {
            $influxPoint->time($point->timestamp->getTimestamp() * 1000000000);
        }

        return $influxPoint;
    }

    /**
     * Convert a raw record to TimeSeriesPoint.
     */
    private function recordToPoint(array $record, string $measurement): TimeSeriesPoint
    {
        $timestamp = null;
        if (isset($record['_time'])) {
            $timestamp = new \DateTimeImmutable($record['_time']);
        }

        // Extract tags (non-underscore prefixed keys that aren't the value)
        $tags = [];
        $fields = [];

        foreach ($record as $key => $value) {
            if (str_starts_with($key, '_')) {
                if ($key === '_value') {
                    $fields['value'] = $value;
                } elseif ($key === '_field') {
                    // The field name, use it for the fields array
                    $fields[$value] = $record['_value'] ?? null;
                }
            } elseif (!in_array($key, ['result', 'table'])) {
                $tags[$key] = $value;
            }
        }

        return new TimeSeriesPoint(
            measurement: $measurement,
            tags: $tags,
            fields: $fields,
            timestamp: $timestamp,
        );
    }

    /**
     * Escape special characters in Flux strings.
     */
    private function escapeFluxString(string $value): string
    {
        return addslashes($value);
    }

    /**
     * Get the raw Flux query for debugging.
     */
    public function getFluxQuery(TimeSeriesQuery $query): string
    {
        return $this->buildFluxQuery($query);
    }

    /**
     * Execute a raw Flux query.
     */
    public function rawQuery(string $fluxQuery): TimeSeriesResult
    {
        $queryApi = $this->client->createQueryApi();
        $tables = $queryApi->query($fluxQuery, $this->org);
        return $this->parseResponse($tables);
    }

    /**
     * Get the underlying InfluxDB client for advanced operations.
     */
    public function getClient(): Client
    {
        return $this->client;
    }
}
