<?php

declare(strict_types=1);
namespace App\Sensor\Security\Voter;

use App\Sensor\Entity\Sensor;
use App\User\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class SensorVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Sensor && in_array($attribute, [
                'SENSOR_VIEW',
                'SENSOR_EDIT',
                'SENSOR_DELETE',
                'SENSOR_SHARE'
            ]);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Sensor $sensor */
        $sensor = $subject;

        // Owner has full access
        if ($sensor->getUser() === $user) {
            return true;
        }

        // Check public access
        if ($sensor->isPublic() && $attribute === 'SENSOR_VIEW') {
            return true;
        }

        // Check specific permissions
        foreach ($sensor->getAccessPermissions() as $access) {
            if ($access->getUser() === $user) {
                return match ($attribute) {
                    'SENSOR_VIEW' => true,
                    'SENSOR_EDIT' => in_array($access->getAccessLevel(), ['WRITE', 'ADMIN']),
                    'SENSOR_SHARE' => $access->getAccessLevel() === 'ADMIN',
                    'SENSOR_DELETE' => false, // Only owner can delete
                    default => false,
                };
            }
        }

        return false;
    }
}
