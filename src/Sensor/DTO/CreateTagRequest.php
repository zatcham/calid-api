<?php

declare(strict_types=1);

namespace App\Sensor\DTO;

use App\Sensor\Validator\UniqueTagName;
use Symfony\Component\Validator\Constraints as Assert;

class CreateTagRequest
{
    #[Assert\NotBlank(message: 'Tag name is required')]
    #[Assert\Length(
        min: 2,
        max: 50,
        minMessage: 'Tag name must be at least {{ limit }} characters long',
        maxMessage: 'Tag name cannot be longer than {{ limit }} characters'
    )]
    #[UniqueTagName]
    public string $name;
}