<?php

namespace App\Support;

use App\Services\AbsenceSync;

/**
 * Tells which days of a trip were not written to Pritomnost, because the traveller has another absence there.
 * Names the days only, not the kind of the other absence: that may be a sick leave.
 */
final class TakenDaysWarning
{
    private const DAYS_TAKEN = 'Cestujúci už má v Dochádzke na niektoré dni inú neprítomnosť, cesta sa na ne nezapísala: :days.';

    public static function for(AbsenceSync $absences): ?string
    {
        if ($absences->takenDays === []) {
            return null;
        }

        return __(self::DAYS_TAKEN, ['days' => implode(', ', array_map(SlovakDate::date(...), $absences->takenDays))]);
    }
}
