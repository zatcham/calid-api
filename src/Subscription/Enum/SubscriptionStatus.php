<?php

declare(strict_types=1);

namespace App\Subscription\Enum;

enum SubscriptionStatus: string
{
    case PENDING = 'pending';
    case ACTIVE = 'active';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';
    case SUSPENDED = 'suspended';
    case FAILED = 'failed';
    case TRIAL = 'trial';
    case PAST_DUE = 'past_due';
}