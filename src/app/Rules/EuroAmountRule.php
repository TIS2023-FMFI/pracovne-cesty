<?php

namespace App\Rules;

use App\ValueObjects\EuroAmount;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An amount in euros the documents can print and write out in words (QA 13. 12.): "12 €" and "150,-" pass,
 * "abc" or "cca 150" do not. The message is the same for every field, it stands right under it.
 */
final class EuroAmountRule implements ValidationRule
{
    public const MESSAGE = 'Zadajte sumu v eurách číslom, napr. 150 alebo 150,50.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || EuroAmount::parse($value) === null) {
            $fail(__(self::MESSAGE));
        }
    }
}
