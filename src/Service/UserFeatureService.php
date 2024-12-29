<?php

namespace App\Service;

use App\Entity\User;
use App\Enum\SubscriptionTier;

/**
 * Service for user feature operations.
 *
 */
class UserFeatureService
{
    public function updateUserFeatures(User $user, SubscriptionTier $tier) : void
    {
        $features = $tier->getFeatures();

    }
}