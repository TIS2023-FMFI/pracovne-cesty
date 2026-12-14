<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Which trips a list of trips shows (1.7.9, O29, QA 13. 12.): the current ones by default, the trips starting
 * in one chosen year, or all of them. Value Object: the three choices and the query they make live in one
 * place instead of a nullable year whose null meant two different things.
 */
final class TripListPeriod
{
    public const CURRENT = 'current';

    public const ALL = 'all';

    private function __construct(private readonly string $choice, private readonly ?int $year) {}

    /**
     * The period asked for by the query parameter. The secretariat's work queues list every year unless
     * a year is chosen: a trip from December still waits for confirmation or accounting in January.
     */
    public static function fromQuery(mixed $parameter, bool $isWorkQueue): self
    {
        if ($parameter === self::ALL || ($parameter === null && $isWorkQueue)) {
            return new self(self::ALL, null);
        }
        if (is_string($parameter) && preg_match('/^\d{4}$/', $parameter) === 1) {
            return new self($parameter, (int) $parameter);
        }

        return new self(self::CURRENT, null);
    }

    public function applyTo(Builder|HasMany $trips): Builder|HasMany
    {
        return match ($this->choice) {
            self::ALL => $trips,
            self::CURRENT => $trips->current(),
            default => $trips->whereYear('datetime_start', $this->year),
        };
    }

    /** The year chosen in the switch, null for the current trips and for all years. */
    public function year(): ?int
    {
        return $this->year;
    }

    /** Whether the switch option with this value is the chosen one. */
    public function isChosen(string|int $optionValue): bool
    {
        return $this->choice === (string) $optionValue;
    }
}
