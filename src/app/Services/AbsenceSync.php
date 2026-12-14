<?php

namespace App\Services;

/**
 * How writing the absences of a trip to Pritomnost went: not needed (the traveller is not in Pritomnost or nothing
 * that Pritomnost shows changed), done, or failed (the trip itself is saved all the same).
 */
enum AbsenceSync
{
    case NOT_NEEDED;
    case DONE;
    case FAILED;

    public static function of(bool $written): self
    {
        return $written ? self::DONE : self::FAILED;
    }

    public function failed(): bool
    {
        return $this === self::FAILED;
    }
}
