<?php

declare(strict_types=1);

namespace App\Shared\TimeSeries;

/**
 * Fluent query builder for time series queries.
 */
class TimeSeriesQuery
{
    private string $measurement;
    private \DateTimeInterface $start;
    private \DateTimeInterface $stop;
    private array $tagFilters = [];
    private array $fieldFilters = [];
    private ?string $aggregation = null;       // mean, sum, max, min, count
    private ?string $aggregationWindow = null; // 1h, 1d, 1w, 1mo
    private ?string $groupBy = null;
    private ?int $limit = null;
    private bool $descending = false;
    private ?string $downsampleWindow = null;
    private ?string $downsampleFn = null;

    private function __construct(string $measurement)
    {
        $this->measurement = $measurement;
        $this->start = new \DateTimeImmutable('-1 hour');
        $this->stop = new \DateTimeImmutable();
    }

    /**
     * Create a new query for a measurement.
     */
    public static function from(string $measurement): self
    {
        return new self($measurement);
    }

    /**
     * Set the time range for the query.
     */
    public function range(\DateTimeInterface $start, \DateTimeInterface $stop): self
    {
        $this->start = $start;
        $this->stop = $stop;
        return $this;
    }

    /**
     * Filter by exact tag value.
     */
    public function whereTag(string $tag, string $value): self
    {
        $this->tagFilters[] = [
            'type' => 'equals',
            'tag' => $tag,
            'value' => $value,
        ];
        return $this;
    }

    /**
     * Filter by tag value in a set of values.
     */
    public function whereTagIn(string $tag, array $values): self
    {
        $this->tagFilters[] = [
            'type' => 'in',
            'tag' => $tag,
            'values' => $values,
        ];
        return $this;
    }

    /**
     * Filter by field value with comparison operator.
     */
    public function whereField(string $field, string $operator, mixed $value): self
    {
        $this->fieldFilters[] = [
            'field' => $field,
            'operator' => $operator,
            'value' => $value,
        ];
        return $this;
    }

    /**
     * Apply aggregation function with time window.
     */
    public function aggregate(string $fn, string $window): self
    {
        $this->aggregation = $fn;
        $this->aggregationWindow = $window;
        return $this;
    }

    /**
     * Group results by a tag.
     */
    public function groupBy(string $tag): self
    {
        $this->groupBy = $tag;
        return $this;
    }

    /**
     * Order results descending by time.
     */
    public function orderDesc(): self
    {
        $this->descending = true;
        return $this;
    }

    /**
     * Limit the number of results.
     */
    public function limit(int $limit): self
    {
        $this->limit = $limit;
        return $this;
    }

    /**
     * Downsample data to a larger time window.
     */
    public function downsample(string $window, string $fn = 'mean'): self
    {
        $this->downsampleWindow = $window;
        $this->downsampleFn = $fn;
        return $this;
    }

    /**
     * Build the query representation.
     */
    public function build(): array
    {
        return [
            'measurement' => $this->measurement,
            'start' => $this->start,
            'stop' => $this->stop,
            'tagFilters' => $this->tagFilters,
            'fieldFilters' => $this->fieldFilters,
            'aggregation' => $this->aggregation,
            'aggregationWindow' => $this->aggregationWindow,
            'groupBy' => $this->groupBy,
            'limit' => $this->limit,
            'descending' => $this->descending,
            'downsampleWindow' => $this->downsampleWindow,
            'downsampleFn' => $this->downsampleFn,
        ];
    }

    // Getters for adapter implementations
    public function getMeasurement(): string
    {
        return $this->measurement;
    }

    public function getStart(): \DateTimeInterface
    {
        return $this->start;
    }

    public function getStop(): \DateTimeInterface
    {
        return $this->stop;
    }

    public function getTagFilters(): array
    {
        return $this->tagFilters;
    }

    public function getFieldFilters(): array
    {
        return $this->fieldFilters;
    }

    public function getAggregation(): ?string
    {
        return $this->aggregation;
    }

    public function getAggregationWindow(): ?string
    {
        return $this->aggregationWindow;
    }

    public function getGroupBy(): ?string
    {
        return $this->groupBy;
    }

    public function getLimit(): ?int
    {
        return $this->limit;
    }

    public function isDescending(): bool
    {
        return $this->descending;
    }

    public function getDownsampleWindow(): ?string
    {
        return $this->downsampleWindow;
    }

    public function getDownsampleFn(): ?string
    {
        return $this->downsampleFn;
    }
}
