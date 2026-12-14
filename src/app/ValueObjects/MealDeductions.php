<?php

namespace App\ValueObjects;

use App\Enums\Meal;
use Closure;

/**
 * Value Object: the meals a traveller does not claim, day by day, always exactly as long as the trip.
 *
 * Stored as a string of flags, three per day ("1" = not claimed); this class is the only place that knows
 * that encoding, so a string that is too short or too long can no longer be read past its end (#204).
 */
final class MealDeductions
{
    private const DEDUCTED = '1';

    private const CLAIMED = '0';

    private function __construct(private readonly string $flags) {}

    /**
     * Reads stored flags and fits them to the trip: missing days are claimed, days beyond the trip dropped.
     */
    public static function fromFlags(?string $flags, int $days): self
    {
        $length = self::flagCount($days);

        return new self(str_pad(substr((string) $flags, 0, $length), $length, self::CLAIMED));
    }

    /**
     * @param  Closure(int $day, Meal $meal): bool  $isTicked  whether the traveller ticked that meal as not claimed
     */
    public static function fromTicked(int $days, Closure $isTicked): self
    {
        $flags = '';
        for ($day = 0; $day < $days; $day++) {
            foreach (Meal::cases() as $meal) {
                $flags .= $isTicked($day, $meal) ? self::DEDUCTED : self::CLAIMED;
            }
        }

        return new self($flags);
    }

    /**
     * @param  int  $day  zero-based day of the trip
     */
    public function isDeducted(int $day, Meal $meal): bool
    {
        return ($this->flags[self::flagCount($day) + $meal->value] ?? self::CLAIMED) === self::DEDUCTED;
    }

    public function toFlags(): string
    {
        return $this->flags;
    }

    private static function flagCount(int $days): int
    {
        return $days * count(Meal::cases());
    }
}
