<?php
namespace App\Service;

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

    public function __construct(ClientInterface $httpClient, string $url, string $token, string $bucket, string $org)
    {
        $options = [
            "url" => $url,
            "token" => $token,
            "bucket" => $bucket,
            "org" => $org,
            "httpClient" => $httpClient,
            "precision" => 'ns'
 // or WriteType::S depending on your precision need
        ];

        $this->client = new Client($options);
        $this->bucket = $bucket;
        $this->org = $org;
    }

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

            if (isset($pointData['time'])) {
                $point->time($pointData['time']);
            }

            return $point;
        }, $data);

        // Assuming $data is an array of points
        $writeApi->write($points, 'ns', $this->bucket, $this->org);
    }

    public function queryData(string $query): array
    {
        $queryApi = $this->client->createQueryApi();
        return $queryApi->query($query, $this->org);
    }
}
