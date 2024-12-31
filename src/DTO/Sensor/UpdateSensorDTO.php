<?php
declare(strict_types=1);

namespace App\DTO\Sensor;

use Symfony\Component\Validator\Constraints as Assert;

class UpdateSensorDTO
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(min: 1, max: 255)]
        public readonly string $sensorName,

        #[Assert\Length(max: 255)]
        public readonly ?string $sensorLocation = null,

        public readonly ?bool $enabled = true,
    ) {
    }
}