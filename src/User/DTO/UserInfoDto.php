<?php

declare(strict_types=1);

namespace App\User\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final class UserInfoDto
{
    public function __construct(
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Length(max: 100)]
        public ?string $first_name = null,

        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Length(max: 100)]
        public ?string $last_name = null,

        #[Assert\Email(message: 'Please provide a valid email address')]
        #[Assert\Length(max: 180)]
        public ?string $email = null,
    ) {
    }
}
