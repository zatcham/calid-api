<?php
declare(strict_types=1);

namespace App\User\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class ChangePasswordDTO
{
    public function __construct(
        #[Assert\NotBlank(message: 'Current password is required')]
        public readonly string $currentPassword,

        #[Assert\NotBlank(message: 'New password is required')]
        #[Assert\Length(
            min: 8,
            minMessage: 'Password must be at least {{ limit }} characters long'
        )]
        #[Assert\Regex(
            pattern: '/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z\d]{8,}$/',
            message: 'Password must contain at least one letter and one number'
        )]
        public readonly string $newPassword,
    ) {
    }
}