<?php

declare(strict_types=1);
namespace App\Shared\Service;

use DateTime;
use DateTimeZone;
use InfluxDB2\Client;
use InfluxDB2\Point;
use InfluxDB2\Service\DeleteService;
use Psr\Http\Client\ClientInterface;

class InfluxDBService
{
    private Client $client;
    private string $bucket;
    private string $org;

    /**
     * InfluxDBService constructor.
     * @param ClientInterface $httpClient
     * @param string $url
     * @param string $token
     * @param string $bucket
     * @param string $org
     */
    public function __construct(ClientInterface $httpClient, string $url, string $token, string $bucket, string $org)
    { // Service variables are set in services.yaml from env
        $options = [
            "url" => $url,
            "token" => $token,
            "bucket" => $bucket,
            "org" => $org,
            "httpClient" => $httpClient, // Guzzle is bloated so we wont use it
            "precision" => 'ns' // Not sure if this much precision is needed TODO: Check
        ];

        $this->client = new Client($options);
        $this->bucket = $bucket;
        $this->org = $org;
    }

    /**
     * Write data to InfluxDB using the InfluxDB2 PHP client
     * @param array $data
     * @return void
     * @throws \Exception
     */
    public function writeData(array $data): void
    {
        $writeApi = $this->client->createWriteApi();

        $points = array_map(function ($pointData) {
            $point = new Point($pointData['measurement']);

            if (isset($pointData['tags'])) {
                foreach ($pointData['tags'] as $key => $value) {
                    $point->addTag($key, $value);
                }
            }

            if (isset($pointData['fields'])) {
                foreach ($pointData['fields'] as $key => $value) {
                    $point->addField($key, $value);
                }
            }

            if (isset($pointData['time'])) { // Time should arrive as ISO8601 and sent as ns
                $dateTime = new DateTime($pointData['time'], new DateTimeZone('UTC'));
                $point->time($dateTime->getTimestamp() * 1000000000);
            }

            return $point;
        }, $data);

        // Assuming $data is an array of points
        $writeApi->write($points, 'ns', $this->bucket, $this->org);
    }

    /**
     * Query data from InfluxDB using the InfluxDB2 PHP client
     * @param string $query
     * @return array
     */
    public function queryData(string $query): array
    {
        $queryApi = $this->client->createQueryApi();
        return $queryApi->query($query, $this->org);
    }

    public function deleteRange(\DateTimeInterface $start, \DateTimeInterface $stop, string $predicate): void
    {
        /** @var DeleteService $deleteApi */
        $deleteApi = $this->client->createDeleteApi();
        $deleteApi->delete($start, $stop, $predicate, $this->bucket, $this->org);
    }

    /**
     * Get the last seen time of a sensor from InfluxDB
     * @param string $unique_id
     * @return String
     */
    public function getLastSeenFromInflux(string $unique_id): string {
        try {
            $query = sprintf(
                'from(bucket: "%s") |> range(start: -7d, stop: now()) |> filter(fn: (r) => r._measurement == "sensorData" and r.sensor_id == "%s") |> last()',
                $this->bucket,
                $unique_id
            );

            $response = $this->queryData($query);

            // Check if the response contains any data
            if (empty($response)) {
                throw new \Exception('No data returned from query');
            }

            $records = array_merge(...array_map(function ($table): array {
                return $table->records;
            }, $response));

            // Check if any records are available
            if (empty($records)) {
                throw new \Exception('No records found');
            }

            $values = array_map(function ($record): array {
                return $record->values;
            }, $records);

            // check if _time is available
            if (empty($values[0]['_time'])) {
                throw new \Exception('No _time field in records');
            }

            // parse the last seen time into ISO8601
            $lastSeen = new \DateTime($values[0]['_time']);
            return $lastSeen->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            error_log('Error querying InfluxDB: ' . $e->getMessage());
            return 'Not seen recently'; // TODO : ?
        }
    }
}
