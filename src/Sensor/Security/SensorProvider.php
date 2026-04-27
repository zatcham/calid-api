<?php

declare(strict_types=1);
namespace App\Sensor\Security;

use App\Sensor\Entity\Sensor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

class SensorProvider implements UserProviderInterface
{
    private EntityManagerInterface $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    /**
     * Get sensor by unique ID
     * @param string $identifier
     * @return UserInterface
     */
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $sensor = $this->em->getRepository(Sensor::class)->findOneBy(['unique_id' => $identifier]);

        if (!$sensor) {
            throw new UserNotFoundException();
        }

        return new SensorUser($sensor);
    }

    /**
     * Refreshes sensor user
     * @param UserInterface $user
     * @return UserInterface
     */
    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof SensorUser) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUsername());
    }

    /**
     * Checks if class is supported
     * @param string $class
     * @return bool
     */
    public function supportsClass(string $class): bool
    {
        return SensorUser::class === $class;
    }
}
