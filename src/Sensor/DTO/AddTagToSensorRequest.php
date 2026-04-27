<?php

declare(strict_types=1);

namespace App\Sensor\DTO;

use Symfony\Component\Serializer\Annotation\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

class AddTagToSensorRequest
{
    #[Assert\NotBlank(message: 'Sensor ID is required')]
    #[SerializedName('sensor_id')]
    public string $sensorId;

    #[Assert\NotBlank(message: 'Tag ID is required')]
    #[SerializedName('tag_id')]
    public string $tagId;
}