<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Annotation\SerializedName;

class AddTagToSensorRequest
{
    #[Assert\NotBlank(message: 'Sensor ID is required')]
    #[SerializedName('sensor_id')]
    public string $sensorId;

    #[Assert\NotBlank(message: 'Tag ID is required')]
    #[SerializedName('tag_id')]
    public string $tagId;
}