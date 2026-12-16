<?php

namespace App\Enums;

enum TripType: int
{
    case DOMESTIC = 0;
    case FOREIGN = 1;

    public function label(): string
    {
        return match ($this) {
            self::DOMESTIC => __('Tuzemská'),
            self::FOREIGN => __('Zahraničná')
        };
    }
}
