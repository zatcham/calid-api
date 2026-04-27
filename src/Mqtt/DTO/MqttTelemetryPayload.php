<?php

declare(strict_types=1);
// src/Mqtt/DTO/MqttTelemetryPayload.php

namespace App\Mqtt\DTO;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Represents the standardized structure for incoming sensor data.
 * The payload is an object containing multiple readings, each with a value and unit.
 */
class MqttTelemetryPayload
{
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $messageId;

    #[Assert\NotBlank]
    #[Assert\DateTime(format: \DateTimeInterface::ISO8601)]
    public string $timestamp;

    #[Assert\NotBlank]
    #[Assert\Type('array')]
    #[Assert\All([
        new Assert\Collection([
            'fields' => [
                'value' => new Assert\Required([new Assert\Type('numeric')]),
                'unit' => new Assert\Required([new Assert\Type('string')]),
            ]
        ])
    ])]
    public array $data;

    #[Assert\NotBlank]
    #[Assert\Length(64)]
    public string $checksum;
}