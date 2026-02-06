<?php

namespace App\Shared\Service;

use App\Shared\Repository\RetentionPolicyRepository;

class DataAggregationService
{
    public function __construct(
        private readonly InfluxDBService $influxDBService,
        private readonly RetentionPolicyRepository $retentionPolicyRepository,
    ) {}

    /**
     * Downsample old data based on retention policy aggregation intervals.
     * Returns aggregated points count (approximate).
     */
    public function aggregate(?string $dataType = null): int
    {
        $policies = $dataType
            ? array_filter([$this->retentionPolicyRepository->findByDataType($dataType)])
            : $this->retentionPolicyRepository->findAll();

        $count = 0;
        foreach ($policies as $policy) {
            if (!$policy->getAggregationInterval()) {
                continue;
            }
            $flux = sprintf(
                'from(bucket: "%s") |> range(start: -%sd) |> filter(fn: (r) => r.data_type == "%s") |> aggregateWindow(every: %s, fn: mean, createEmpty: false) |> to(bucket: "%s_agg", org: "%s")',
                $_ENV['INFLUXDB_BUCKET'],
                $policy->getRetentionDays(),
                $policy->getDataType(),
                $policy->getAggregationInterval(),
                $_ENV['INFLUXDB_BUCKET'],
                $_ENV['INFLUXDB_ORG'],
            );
            $this->influxDBService->queryData($flux);
            ++$count;
        }

        return $count;
    }
}
