<?php

namespace App\User\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class UserInfoDto
{
    public function __construct(
        #[Assert\NotBlank(allowNull: true)]
        public ?string $first_name = null,

        #[Assert\NotBlank(allowNull: true)]
        public ?string $last_name = null,

        #[Assert\Email]
        public ?string $email = null,
    ) {
    }
}
