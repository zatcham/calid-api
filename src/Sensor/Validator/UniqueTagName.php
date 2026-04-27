<?php

declare(strict_types=1);
namespace App\Sensor\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute]
class UniqueTagName extends Constraint
{
    public string $message = 'A tag with the name "{{ name }}" already exists.';
}