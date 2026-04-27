<?php

declare(strict_types=1);
// src/Validator/UniqueTagNameValidator.php
namespace App\Sensor\Validator;

use App\Sensor\Repository\SensorTagsRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class UniqueTagNameValidator extends ConstraintValidator
{
    public function __construct(
        private SensorTagsRepository $tagsRepository,
        private Security $security
    ) {}

    public function validate($value, Constraint $constraint): void
    {
        if (null === $value || '' === $value) {
            return;
        }

        $existingTag = $this->tagsRepository->findOneBy([
            'name' => $value,
            'user' => $this->security->getUser()
        ]);

        if ($existingTag) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ name }}', $value)
                ->addViolation();
        }
    }
}