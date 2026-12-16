<?php

namespace App\Support;

/** A number of days with the noun in the form Slovak needs for it. */
final class SlovakDays
{
    /** "1 deň", "3 dni", "10 dní" */
    public static function count(int $days): string
    {
        return $days.' '.self::form($days, 'deň', 'dni', 'dní');
    }

    /** "1 pracovný deň", "4 pracovné dni", "11 pracovných dní" */
    public static function workingCount(int $days): string
    {
        return $days.' '.self::form($days, 'pracovný deň', 'pracovné dni', 'pracovných dní');
    }

    /** After "do": "1 dňa", "3 dní", "10 dní" */
    public static function within(int $days): string
    {
        return $days.' '.self::form($days, 'dňa', 'dní', 'dní');
    }

    private static function form(int $days, string $one, string $few, string $many): string
    {
        return match (true) {
            $days === 1 => $one,
            $days >= 2 && $days <= 4 => $few,
            default => $many,
        };
    }
}
