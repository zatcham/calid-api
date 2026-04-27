<?php

declare(strict_types=1);
namespace App\Sensor\Security\Badge;

use Symfony\Component\Security\Http\Authenticator\Passport\Badge\BadgeInterface;

class SensorBadge implements BadgeInterface
{
    private bool $resolved = false;

    /**
     * @return void
     */
    public function markResolved(): void
    {
        $this->resolved = true;
    }

    /**
     * @return bool
     */
    public function isResolved(): bool
    {
        return $this->resolved;
    }
}
