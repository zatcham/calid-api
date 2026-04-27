<?php

declare(strict_types=1);

namespace App\Mqtt\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class MqttFirmwareStatusPayload
{
    #[Assert\NotBlank]
    #[Assert\Choice(['in_progress', 'completed', 'failed', 'rolled_back'])]
    public string $status;

    #[Assert\Type('integer')]
    #[Assert\Range(min: 0, max: 100)]
    public ?int $progress = null;
}
