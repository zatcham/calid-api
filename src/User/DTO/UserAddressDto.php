<?php

declare(strict_types=1);

namespace App\User\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final class UserAddressDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'Address line is required')]
        #[Assert\Length(max: 255)]
        public string $address_line,

        #[Assert\NotBlank(message: 'City is required')]
        #[Assert\Length(max: 100)]
        public string $city,

        #[Assert\NotBlank(message: 'Country is required')]
        #[Assert\Length(max: 100)]
        public string $country,

        #[Assert\NotBlank(message: 'Post code is required')]
        #[Assert\Length(max: 20)]
        public string $post_code,

        #[Assert\NotBlank(message: 'County is required')]
        #[Assert\Length(max: 100)]
        public string $county,

        #[Assert\Length(max: 255)]
        public ?string $address_line_2 = null,

        #[Assert\Length(max: 255)]
        public ?string $company_name = null,

        #[Assert\Length(max: 50)]
        public ?string $vat_number = null,
    ) {
    }
}
