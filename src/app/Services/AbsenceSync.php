<?php

namespace App\Services;

use Carbon\CarbonInterface;

/**
 * How writing the absences of a trip to Pritomnost went: not needed (the traveller is not in Pritomnost or nothing
 * that Pritomnost shows changed), done, or failed (the trip itself is saved all the same). When done, it also knows
 * the days of the trip that another absence of the traveller already takes: that absence stays, the trip's is not written.
 */
final readonly class AbsenceSync
{
    /** @param list<CarbonInterface> $takenDays */
    private function __construct(
        private bool $failed,
        public array $takenDays,
    ) {}

    public static function notNeeded(): self
    {
        return new self(failed: false, takenDays: []);
    }

    public static function failure(): self
    {
        return new self(failed: true, takenDays: []);
    }

    public static function removed(): self
    {
        return new self(failed: false, takenDays: []);
    }

    /** @param  list<CarbonInterface>  $takenDays */
    public static function written(array $takenDays): self
    {
        return new self(failed: false, takenDays: $takenDays);
    }

    public function failed(): bool
    {
        return $this->failed;
    }
}
