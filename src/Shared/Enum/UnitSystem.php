<?php
namespace App\Shared\Enum;

enum UnitSystem: string
{
    case METRIC = 'metric';
    case IMPERIAL = 'imperial';
    case US = 'us';
}
