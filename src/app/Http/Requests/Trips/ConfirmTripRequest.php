<?php

namespace App\Http\Requests\Trips;

use App\Models\BusinessTrip;
use App\Rules\UnusedTripIdentifier;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The secretariat confirms a trip: the identifier from SOFIA, and for a traveller outside the staff the number
 * that links them to Pritomnost.
 */
class ConfirmTripRequest extends FormRequest
{
    private const IDENTIFIER = 'sofia_id';

    public function authorize(): bool
    {
        // Only the secretariat reaches the route (permission to process trips)
        return true;
    }

    public function rules(): array
    {
        return [self::IDENTIFIER => ['required', 'string', 'max:40', new UnusedTripIdentifier($this->trip())]];
    }

    public function identifier(): string
    {
        return $this->validated(self::IDENTIFIER);
    }

    private function trip(): BusinessTrip
    {
        return $this->route('trip');
    }
}
