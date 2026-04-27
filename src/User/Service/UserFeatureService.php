<?php

declare(strict_types=1);

namespace App\User\Service;

use App\Subscription\Enum\SubscriptionTier;
use App\User\Entity\User;
use App\User\Service\FeatureFlagService;

/**
 * Service for user feature operations.
 *
 */
class UserFeatureService
{
    public function __construct(private readonly FeatureFlagService $featureFlagService)
    {
    }

    public function updateUserFeatures(User $user, SubscriptionTier $tier) : void
    {
        $features = $tier->getFeatures();

    }
}
