<?php

namespace App\Rules;

use App\ValueObjects\Iban;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The typed account number, spaces left aside, has valid IBAN check digits. An organiser abroad may have no
 * IBAN at all (USA, Canada, Japan …): with orIbanlessAccount() any account that does not claim to be an IBAN
 * passes, up to the length of the column.
 */
final class ValidIban implements ValidationRule
{
    public const MESSAGE = 'IBAN má preklep, skontrolujte ho.';

    public const TOO_LONG_MESSAGE = 'Číslo účtu môže mať najviac 34 znakov.';

    private const MAX_LENGTH = 34;

    private function __construct(private readonly bool $acceptsIbanlessAccount) {}

    public static function required(): self
    {
        return new self(false);
    }

    public static function orIbanlessAccount(): self
    {
        return new self(true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__(self::MESSAGE));

            return;
        }
        $account = Iban::of($value);
        if ($this->acceptsIbanlessAccount && ! $account->looksLikeIban()) {
            if (strlen((string) $account) > self::MAX_LENGTH) {
                $fail(__(self::TOO_LONG_MESSAGE));
            }

            return;
        }
        if (! $account->hasValidCheckDigits()) {
            $fail(__(self::MESSAGE));
        }
    }
}
