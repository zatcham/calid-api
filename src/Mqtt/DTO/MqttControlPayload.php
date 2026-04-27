<?php

declare(strict_types=1);
// src/Mqtt/DTO/MqttControlPayload.php

namespace App\Mqtt\DTO;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Represents a command sent from the backend to a sensor.
 */
class MqttControlPayload
{
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $commandId;

    #[Assert\NotBlank]
    #[Assert\Choice(['REBOOT', 'SET_INTERVAL', 'FIRMWARE_UPDATE', 'CALIBRATE'])]
    public string $command;

    #[Assert\Type('array')]
    public array $parameters = [];

    #[Assert\NotBlank]
    #[Assert\DateTime(format: \DateTimeInterface::ATOM)]
    public string $timestamp;
}
