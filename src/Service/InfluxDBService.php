<?php
namespace App\Service;

use DateTime;
use DateTimeZone;
use InfluxDB2\Client;
use InfluxDB2\Point;
use InfluxDB2\WriteType;
use Psr\Http\Client\ClientInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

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
}
