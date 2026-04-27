<?php

declare(strict_types=1);

namespace App\Sensor\DTO;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Constraints as Assert;

class SensorDataQuery
{
    #[Assert\NotBlank(message: 'At least one sensor ID is required.')]
    #[Assert\Type('array')]
    public readonly array $sensorIds;

    #[Assert\Type('\DateTimeInterface')]
    public readonly \DateTimeInterface $startDate;

    #[Assert\Type('\DateTimeInterface')]
    public readonly \DateTimeInterface $endDate;

    #[Assert\Type('array')]
    public readonly array $dataTypes;

    public function __construct(Request $request)
    {
        $this->sensorIds = $request->query->all('sensorIds', []);
        $this->dataTypes = $request->query->all('dataTypes', []);

        // Set robust defaults and parse dates
        $this->startDate = new \DateTime($request->query->get('startDate', '-7 days'));
        $this->endDate = new \DateTime($request->query->get('endDate', 'now'));
    }
}