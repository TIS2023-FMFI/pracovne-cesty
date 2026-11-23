<?php

namespace App\Rules;

use App\ValueObjects\Iban;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The typed account number, spaces left aside, has valid IBAN check digits. */
final class ValidIban implements ValidationRule
{
    public const MESSAGE = 'IBAN má preklep, skontrolujte ho.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Iban::of($value)->hasValidCheckDigits()) {
            $fail(self::MESSAGE);
        }
    }
}
