<?php

namespace App\Support;

/** A number of days with the noun in the form its language needs; trans_choice knows the Slovak forms 1, 2-4 and the rest. */
final class DayCount
{
    /** "1 deň", "3 dni", "10 dní" */
    public static function of(int $days): string
    {
        return trans_choice(':count deň|:count dni|:count dní', $days);
    }

    /** "1 pracovný deň", "4 pracovné dni", "11 pracovných dní" */
    public static function working(int $days): string
    {
        return trans_choice(':count pracovný deň|:count pracovné dni|:count pracovných dní', $days);
    }

    /** After "do": "1 dňa", "3 dní", "10 dní" */
    public static function within(int $days): string
    {
        return trans_choice(':count dňa|:count dní|:count dní', $days);
    }
}
