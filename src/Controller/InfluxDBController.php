<?php
namespace App\Controller;

use App\Service\InfluxDBService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

class InfluxDBController extends AbstractController
{
    private InfluxDBService $influxDBService;

    public function __construct(InfluxDBService $influxDBService)
    {
        $this->influxDBService = $influxDBService;
    }

    #[Route("/write", name: "write_data", methods: ["POST"])]
    public function writeData(): JsonResponse
    {
        // Example data to write
        $data = [
            [
                'measurement' => 'temperature',
                'tags' => [
                    'location' => 'office'
                ],
                'fields' => [
                    'value' => 23.5
                ],
                'time' => time() * 1000000000 // Nanoseconds since epoch
            ]
        ];

        $this->influxDBService->writeData($data);

        return new JsonResponse(['status' => 'success']);
    }

    #[Route("/query", name: "query_data", methods: ["GET"])]
    public function queryData(): JsonResponse
    {
        try {
            $query = 'from(bucket: "' . $_ENV['INFLUXDB_BUCKET'] . '") |> range(start: -1h) |> filter(fn: (r) => r._measurement == "temperature")';
            $result = $this->influxDBService->queryData($query);

            return new JsonResponse($result);
        } catch (\Exception $e) {
            $this->logger->error('Failed to query data from InfluxDB', ['exception' => $e]);
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
}
