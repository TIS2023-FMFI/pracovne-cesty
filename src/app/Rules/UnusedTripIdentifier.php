<?php

namespace App\Rules;

use App\Models\BusinessTrip;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The identifier from SOFIA must not belong to another trip (the placeholder '0000' may repeat).
 */
final class UnusedTripIdentifier implements ValidationRule
{
    public function __construct(private readonly BusinessTrip $trip) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // An identifier that is no text is refused by the other rules of the field
        if (is_string($value) && BusinessTrip::isDuplicateSofiaId($value, $this->trip->id)) {
            $fail(__('Tento identifikátor je už v systéme použitý.'));
        }
    }
}
