<?php

declare(strict_types=1);

namespace App\Device\Dto;

use App\Device\Enum\DeviceType;
use Symfony\Component\Validator\Constraints as Assert;

final class DeviceProvisioningDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Hardware ID is required')]
        #[Assert\Length(max: 64)]
        public string $hardware_id,

        #[Assert\NotBlank(message: 'Device type is required')]
        #[Assert\Choice(callback: [DeviceType::class, 'values'], message: 'Invalid device type')]
        public string $device_type,

        #[Assert\NotBlank(message: 'Device name is required')]
        #[Assert\Length(max: 100, maxMessage: 'Device name cannot exceed 100 characters')]
        public string $name,

        public ?array $config = null,
    ) {
    }
}
