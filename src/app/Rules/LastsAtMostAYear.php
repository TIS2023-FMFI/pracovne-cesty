<?php

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * The end of a trip lies at most one year after its start. Guards against a mistyped year (production 16. 11. 2026:
 * a start in 0206 made a trip of 1800 years whose form, one row of meal boxes per day, could no longer be shown).
 * Validates the end field; reads the start from the rest of the form (DataAwareRule).
 */
final class LastsAtMostAYear implements ValidationRule, DataAwareRule
{
    public const MESSAGE = 'Cesta môže trvať najviac jeden rok. Skontrolujte rok začiatku a konca.';

    private array $data = [];

    public function __construct(private readonly string $startField)
    {
    }

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $start = self::parsed($this->data[$this->startField] ?? null);
        $end = self::parsed($value);
        if ($start === null || $end === null) {
            return; // the 'date' rules of both fields report what cannot be read
        }

        if ($end->greaterThan($start->copy()->addYearNoOverflow())) {
            $fail(self::MESSAGE);
        }
    }

    private static function parsed(mixed $value): ?Carbon
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
