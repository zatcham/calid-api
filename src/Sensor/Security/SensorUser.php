<?php

declare(strict_types=1);
namespace App\Sensor\Security;

use App\Sensor\Entity\Sensor;
use Symfony\Component\Security\Core\User\UserInterface;


/**
 * False user entity used for authenticating sensors on the API
 */
class SensorUser implements UserInterface
{
    private Sensor $sensor;

    public function __construct(Sensor $sensor)
    {
        $this->sensor = $sensor;
    }

    public function getRoles(): array
    {
        return ['ROLE_SENSOR'];
    }

    public function getPassword(): ?string
    {
        return null; // Sensors do not have passwords
    }

    public function getSalt(): ?string
    {
        return null; // Not needed for sensors
    }

    public function getUsername(): string
    {
        return $this->sensor->getUniqueId();
    }

    public function eraseCredentials(): void
    {
        // Nothing to do here
    }

    public function getSensor(): Sensor
    {
        return $this->sensor;
    }

    public function getUserIdentifier(): string
    {
        return $this->sensor->getUniqueId();
    }
}
