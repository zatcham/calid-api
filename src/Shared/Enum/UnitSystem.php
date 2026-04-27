<?php

declare(strict_types=1);
namespace App\Shared\Enum;

enum UnitSystem: string
{
    case METRIC = 'metric';
    case IMPERIAL = 'imperial';
    case US = 'us';
}
