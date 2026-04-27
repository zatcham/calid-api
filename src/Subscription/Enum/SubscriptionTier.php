<?php

declare(strict_types=1);

namespace App\Subscription\Enum;

enum SubscriptionTier: string
{
    case BASIC = 'basic';
    case STANDARD = 'standard';
    case PRO = 'pro';
    case PREMIUM = 'premium';
    case ENTERPRISE = 'enterprise';

    public function getPrice(): float
    {
        return match($this) {
            self::BASIC => 9.99,
            self::PRO => 29.99,
            self::ENTERPRISE => 99.99,
            self::PREMIUM => 49.99,
            self::STANDARD => 19.99,
        };
    }

    public function getFeatures(): array
    {
        return match($this) {
            self::BASIC => [
                'max_sensors' => 5,
                'data_retention_days' => 30,
                'alert_limit' => 100,
            ],
            self::PRO => [
                'max_sensors' => 20,
                'data_retention_days' => 90,
                'alert_limit' => 1000,
            ],
            self::ENTERPRISE => [
                'max_sensors' => -1, // unlimited
                'data_retention_days' => 365,
                'alert_limit' => -1, // unlimited
            ],
            self::PREMIUM => [
                'max_sensors' => 50,
                'data_retention_days' => 180,
                'alert_limit' => 500,
            ],
        };
    }
}