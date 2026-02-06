<?php

declare(strict_types=1);

namespace App\User\Service;

use App\Shared\Repository\FeatureFlagRepository;
use Symfony\Contracts\Cache\CacheInterface;

class FeatureFlagService
{
    private const CACHE_TTL = 300; // seconds

    public function __construct(
        private readonly FeatureFlagRepository $repository,
        private readonly CacheInterface $cache,
    ) {
    }

    public function isEnabled(string $feature, mixed $context = null): bool
    {
        $flag = $this->cache->get('feature_flag_' . $feature, function () use ($feature) {
            return $this->repository->findByKey($feature);
        });

        if ($flag === null) {
            return false;
        }

        if (!$flag->isEnabled()) {
            return false;
        }

        // rollout support: simple hash against user identifier if provided
        if (is_object($context) && method_exists($context, 'getUserIdentifier')) {
            $hash = crc32($feature . $context->getUserIdentifier()) % 100;
            return $hash < $flag->getRollout();
        }

        return true;
    }
}
