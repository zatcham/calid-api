<?php

declare(strict_types=1);

namespace App\Sensor\Controller;

use App\Sensor\Entity\Sensor;
use App\Sensor\Repository\SensorRepository;
use App\Sensor\Service\InfluxQueryBuilder;
use App\Shared\Response\ApiErrorCode;
use App\Shared\Response\ApiResponseTrait;
use App\Shared\Service\InfluxDBService;
use App\User\Entity\User;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sensors', name: 'api.v1.sensors.analytics.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[OA\Tag(name: 'Sensor Analytics', description: 'Sensor data analytics and aggregations')]
class SensorAnalyticsController extends AbstractController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SensorRepository $sensorRepository,
        private readonly InfluxDBService $influxDBService,
        private readonly InfluxQueryBuilder $queryBuilder,
        #[Autowire('%env(INFLUXDB_BUCKET)%')] private readonly string $influxDbBucket,
    ) {}

    #[Route('/{id}/analytics', name: 'get', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(
        summary: 'Get sensor analytics',
        description: 'Returns aggregated analytics for a sensor over a specified period'
    )]
    #[OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Parameter(name: 'period', in: 'query', schema: new OA\Schema(type: 'string', enum: ['1h', '6h', '24h', '7d', '30d', '90d'], default: '24h'))]
    #[OA\Parameter(name: 'data_type', in: 'query', schema: new OA\Schema(type: 'string', description: 'Filter by data type (e.g., temperature, humidity)'))]
    #[OA\Response(response: 200, description: 'Sensor analytics')]
    #[OA\Response(response: 404, description: 'Sensor not found')]
    public function getAnalytics(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $sensor = $this->sensorRepository->find($id);

        if (!$sensor || $sensor->getUser() !== $user) {
            return $this->notFoundResponse('Sensor not found');
        }

        $period = $request->query->get('period', '24h');
        $dataType = $request->query->get('data_type');

        $validPeriods = ['1h', '6h', '24h', '7d', '30d', '90d'];
        if (!in_array($period, $validPeriods, true)) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'Invalid period. Valid values: ' . implode(', ', $validPeriods));
        }

        try {
            $analytics = $this->calculateAnalytics($sensor, $period, $dataType);
            return $this->successResponse([
                'sensor_id' => $sensor->getId(),
                'sensor_name' => $sensor->getName(),
                'period' => $period,
                'analytics' => $analytics,
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse(ApiErrorCode::INFLUXDB_ERROR, 'Failed to retrieve analytics: ' . $e->getMessage());
        }
    }

    #[Route('/{id}/analytics/summary', name: 'summary', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(
        summary: 'Get sensor summary',
        description: 'Returns a quick summary of recent sensor data'
    )]
    public function getSummary(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $sensor = $this->sensorRepository->find($id);

        if (!$sensor || $sensor->getUser() !== $user) {
            return $this->notFoundResponse('Sensor not found');
        }

        try {
            $summary = $this->calculateSummary($sensor);
            return $this->successResponse([
                'sensor_id' => $sensor->getId(),
                'sensor_name' => $sensor->getName(),
                'summary' => $summary,
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse(ApiErrorCode::INFLUXDB_ERROR, 'Failed to retrieve summary: ' . $e->getMessage());
        }
    }

    #[Route('/{id}/analytics/trends', name: 'trends', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[OA\Get(
        summary: 'Get sensor trends',
        description: 'Returns trend analysis comparing current period to previous'
    )]
    #[OA\Parameter(name: 'data_type', in: 'query', required: true, schema: new OA\Schema(type: 'string'))]
    public function getTrends(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $sensor = $this->sensorRepository->find($id);

        if (!$sensor || $sensor->getUser() !== $user) {
            return $this->notFoundResponse('Sensor not found');
        }

        $dataType = $request->query->get('data_type');
        if (!$dataType) {
            return $this->errorResponse(ApiErrorCode::INVALID_INPUT, 'data_type parameter is required');
        }

        try {
            $trends = $this->calculateTrends($sensor, $dataType);
            return $this->successResponse([
                'sensor_id' => $sensor->getId(),
                'sensor_name' => $sensor->getName(),
                'data_type' => $dataType,
                'trends' => $trends,
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse(ApiErrorCode::INFLUXDB_ERROR, 'Failed to calculate trends: ' . $e->getMessage());
        }
    }

    private function calculateAnalytics(Sensor $sensor, string $period, ?string $dataType): array
    {
        $sensorId = $sensor->getUniqueId();
        $periodStart = $this->periodToFluxRange($period);

        $dataTypeFilter = $dataType
            ? sprintf(' and r.data_type == "%s"', $this->sanitize($dataType))
            : '';

        // Get statistics for each data type
        $statsQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: %s)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s"%s)
                |> group(columns: ["data_type"])
                |> reduce(
                    identity: {count: 0.0, sum: 0.0, min: 0.0, max: 0.0},
                    fn: (r, accumulator) => ({
                        count: accumulator.count + 1.0,
                        sum: accumulator.sum + r._value,
                        min: if accumulator.count == 0.0 or r._value < accumulator.min then r._value else accumulator.min,
                        max: if accumulator.count == 0.0 or r._value > accumulator.max then r._value else accumulator.max
                    })
                )',
            $this->sanitize($this->influxDbBucket),
            $periodStart,
            $this->sanitize($sensorId),
            $dataTypeFilter
        );

        // Simpler approach: get mean, min, max separately
        $meanQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: %s)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s"%s)
                |> group(columns: ["data_type"])
                |> mean()
                |> yield(name: "mean")',
            $this->sanitize($this->influxDbBucket),
            $periodStart,
            $this->sanitize($sensorId),
            $dataTypeFilter
        );

        $minQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: %s)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s"%s)
                |> group(columns: ["data_type"])
                |> min()
                |> yield(name: "min")',
            $this->sanitize($this->influxDbBucket),
            $periodStart,
            $this->sanitize($sensorId),
            $dataTypeFilter
        );

        $maxQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: %s)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s"%s)
                |> group(columns: ["data_type"])
                |> max()
                |> yield(name: "max")',
            $this->sanitize($this->influxDbBucket),
            $periodStart,
            $this->sanitize($sensorId),
            $dataTypeFilter
        );

        $countQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: %s)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s"%s)
                |> group(columns: ["data_type"])
                |> count()
                |> yield(name: "count")',
            $this->sanitize($this->influxDbBucket),
            $periodStart,
            $this->sanitize($sensorId),
            $dataTypeFilter
        );

        $meanResults = $this->influxDBService->queryData($meanQuery);
        $minResults = $this->influxDBService->queryData($minQuery);
        $maxResults = $this->influxDBService->queryData($maxQuery);
        $countResults = $this->influxDBService->queryData($countQuery);

        $analytics = [];

        // Parse results and group by data_type
        foreach ($meanResults as $table) {
            foreach ($table->records ?? [] as $record) {
                $dt = $record->values['data_type'] ?? 'unknown';
                if (!isset($analytics[$dt])) {
                    $analytics[$dt] = ['data_type' => $dt];
                }
                $analytics[$dt]['mean'] = $record->values['_value'] ?? null;
            }
        }

        foreach ($minResults as $table) {
            foreach ($table->records ?? [] as $record) {
                $dt = $record->values['data_type'] ?? 'unknown';
                if (isset($analytics[$dt])) {
                    $analytics[$dt]['min'] = $record->values['_value'] ?? null;
                }
            }
        }

        foreach ($maxResults as $table) {
            foreach ($table->records ?? [] as $record) {
                $dt = $record->values['data_type'] ?? 'unknown';
                if (isset($analytics[$dt])) {
                    $analytics[$dt]['max'] = $record->values['_value'] ?? null;
                }
            }
        }

        foreach ($countResults as $table) {
            foreach ($table->records ?? [] as $record) {
                $dt = $record->values['data_type'] ?? 'unknown';
                if (isset($analytics[$dt])) {
                    $analytics[$dt]['count'] = (int) ($record->values['_value'] ?? 0);
                }
            }
        }

        return array_values($analytics);
    }

    private function calculateSummary(Sensor $sensor): array
    {
        $sensorId = $sensor->getUniqueId();

        // Get latest values for each data type
        $query = sprintf(
            'from(bucket: "%s")
                |> range(start: -24h)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s")
                |> group(columns: ["data_type"])
                |> last()',
            $this->sanitize($this->influxDbBucket),
            $this->sanitize($sensorId)
        );

        $results = $this->influxDBService->queryData($query);

        $summary = [
            'latest_values' => [],
            'last_seen' => null,
            'data_points_24h' => 0,
        ];

        $latestTime = null;
        foreach ($results as $table) {
            foreach ($table->records ?? [] as $record) {
                $dataType = $record->values['data_type'] ?? 'unknown';
                $summary['latest_values'][$dataType] = [
                    'value' => $record->values['_value'] ?? null,
                    'time' => $record->values['_time'] ?? null,
                ];

                $recordTime = $record->values['_time'] ?? null;
                if ($recordTime && (!$latestTime || $recordTime > $latestTime)) {
                    $latestTime = $recordTime;
                }
            }
        }

        $summary['last_seen'] = $latestTime;

        // Get count of data points in last 24h
        $countQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: -24h)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s")
                |> count()',
            $this->sanitize($this->influxDbBucket),
            $this->sanitize($sensorId)
        );

        $countResults = $this->influxDBService->queryData($countQuery);
        foreach ($countResults as $table) {
            foreach ($table->records ?? [] as $record) {
                $summary['data_points_24h'] += (int) ($record->values['_value'] ?? 0);
            }
        }

        return $summary;
    }

    private function calculateTrends(Sensor $sensor, string $dataType): array
    {
        $sensorId = $sensor->getUniqueId();

        // Get average for current 24h vs previous 24h
        $currentQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: -24h)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s" and r.data_type == "%s")
                |> mean()',
            $this->sanitize($this->influxDbBucket),
            $this->sanitize($sensorId),
            $this->sanitize($dataType)
        );

        $previousQuery = sprintf(
            'from(bucket: "%s")
                |> range(start: -48h, stop: -24h)
                |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s" and r.data_type == "%s")
                |> mean()',
            $this->sanitize($this->influxDbBucket),
            $this->sanitize($sensorId),
            $this->sanitize($dataType)
        );

        $currentResults = $this->influxDBService->queryData($currentQuery);
        $previousResults = $this->influxDBService->queryData($previousQuery);

        $currentValue = null;
        $previousValue = null;

        foreach ($currentResults as $table) {
            foreach ($table->records ?? [] as $record) {
                $currentValue = $record->values['_value'] ?? null;
            }
        }

        foreach ($previousResults as $table) {
            foreach ($table->records ?? [] as $record) {
                $previousValue = $record->values['_value'] ?? null;
            }
        }

        $change = null;
        $changePercent = null;
        $trend = 'stable';

        if ($currentValue !== null && $previousValue !== null && $previousValue != 0) {
            $change = $currentValue - $previousValue;
            $changePercent = ($change / $previousValue) * 100;
            $trend = $change > 0 ? 'increasing' : ($change < 0 ? 'decreasing' : 'stable');
        }

        return [
            'current_24h_avg' => $currentValue,
            'previous_24h_avg' => $previousValue,
            'change' => $change,
            'change_percent' => $changePercent !== null ? round($changePercent, 2) : null,
            'trend' => $trend,
        ];
    }

    private function periodToFluxRange(string $period): string
    {
        return match ($period) {
            '1h' => '-1h',
            '6h' => '-6h',
            '24h' => '-24h',
            '7d' => '-7d',
            '30d' => '-30d',
            '90d' => '-90d',
            default => '-24h',
        };
    }

    private function sanitize(string $value): string
    {
        return str_replace(['"', '\\'], ['', ''], $value);
    }
}
