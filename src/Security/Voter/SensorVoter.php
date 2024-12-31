<?php
declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Sensor;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

class SensorVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, ['SENSOR_VIEW', 'SENSOR_EDIT', 'SENSOR_DELETE'])
            && $subject instanceof Sensor;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof UserInterface) {
            return false;
        }

        /** @var Sensor $sensor */
        $sensor = $subject;

        return match($attribute) {
            'SENSOR_VIEW', 'SENSOR_EDIT', 'SENSOR_DELETE' => $sensor->getUser() === $user,
            default => false,
        };
    }
}