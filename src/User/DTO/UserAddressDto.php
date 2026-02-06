<?php

namespace App\User\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class UserAddressDto
{
    public function __construct(
        #[Assert\NotBlank]
        public string $address_line,

        #[Assert\NotBlank]
        public string $city,

        #[Assert\NotBlank]
        public string $country,

        #[Assert\NotBlank]
        public string $post_code,

        #[Assert\NotBlank]
        public string $county,

        public ?string $address_line_2 = null,

        public ?string $company_name = null,

        public ?string $vat_number = null,
    ) {
    }
}
