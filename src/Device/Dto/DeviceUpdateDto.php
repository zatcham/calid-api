<?php

declare(strict_types=1);

namespace App\Device\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class DeviceUpdateDto
{
    public function __construct(
        #[Assert\Length(max: 100, maxMessage: 'Device name cannot exceed 100 characters')]
        public ?string $name = null,

        #[Assert\Range(min: 10, max: 3600, notInRangeMessage: 'Reporting interval must be between 10 and 3600 seconds')]
        public ?int $reporting_interval = null,

        public ?array $config = null,
    ) {
    }
}
