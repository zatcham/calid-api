<?php

declare(strict_types=1);

namespace App\Shared\TimeSeries;

/**
 * Aggregation functions supported by time series databases.
 */
enum Aggregation: string
{
    case MEAN = 'mean';
    case SUM = 'sum';
    case MIN = 'min';
    case MAX = 'max';
    case COUNT = 'count';
    case FIRST = 'first';
    case LAST = 'last';
    case MEDIAN = 'median';
    case STDDEV = 'stddev';

    /**
     * Get the Flux function name for InfluxDB.
     */
    public function toFlux(): string
    {
        return $this->value;
    }

    /**
     * Get the SQL function name for TimescaleDB.
     */
    public function toSql(): string
    {
        return match ($this) {
            self::MEAN => 'AVG',
            self::SUM => 'SUM',
            self::MIN => 'MIN',
            self::MAX => 'MAX',
            self::COUNT => 'COUNT',
            self::FIRST => 'FIRST',
            self::LAST => 'LAST',
            self::MEDIAN => 'PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY',
            self::STDDEV => 'STDDEV',
        };
    }
}
