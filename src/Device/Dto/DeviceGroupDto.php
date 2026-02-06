<?php

declare(strict_types=1);

namespace App\Device\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class DeviceGroupDto
{
    #[Assert\NotBlank(message: 'Group name is required')]
    #[Assert\Length(max: 100, maxMessage: 'Group name cannot exceed 100 characters')]
    public string $name;

    #[Assert\Length(max: 500, maxMessage: 'Description cannot exceed 500 characters')]
    public ?string $description = null;

    #[Assert\Length(max: 100, maxMessage: 'Location cannot exceed 100 characters')]
    public ?string $location = null;

    #[Assert\Regex(pattern: '/^#[0-9A-Fa-f]{6}$/', message: 'Color must be a valid hex color (e.g., #FF5733)')]
    public ?string $color = null;

    #[Assert\Length(max: 50, maxMessage: 'Icon name cannot exceed 50 characters')]
    public ?string $icon = null;

    /**
     * @var int[]|null
     */
    #[Assert\All([
        new Assert\Type('integer'),
    ])]
    public ?array $device_ids = null;
}
