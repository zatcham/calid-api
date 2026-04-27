<?php

declare(strict_types=1);

namespace App\Shared\Service;

use App\Shared\Repository\RetentionPolicyRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class DataAggregationService
{
    public function __construct(
        private readonly InfluxDBService $influxDBService,
        private readonly RetentionPolicyRepository $retentionPolicyRepository,
        #[Autowire('%env(INFLUXDB_BUCKET)%')] private readonly string $influxDbBucket,
        #[Autowire('%env(INFLUXDB_ORG)%')] private readonly string $influxDbOrg,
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
                'from(bucket: "%s") |> range(start: -%sd) |> filter(fn: (r) => r._measurement == "sensor_telemetry" and r.data_type == "%s") |> aggregateWindow(every: %s, fn: mean, createEmpty: false) |> to(bucket: "%s_agg", org: "%s")',
                $this->influxDbBucket,
                $policy->getRetentionDays(),
                $policy->getDataType(),
                $policy->getAggregationInterval(),
                $this->influxDbBucket,
                $this->influxDbOrg,
            );
            $this->influxDBService->queryData($flux);
            ++$count;
        }

        return $count;
    }
}
