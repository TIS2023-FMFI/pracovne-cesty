<?php

namespace App\Http\Requests\Trips;

use App\Models\BusinessTrip;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The secretariat cancels a trip. Its form sends nothing; a reason filled in anyway replaces the traveller's one.
 */
class CancelTripRequest extends FormRequest
{
    private const REASON = 'cancellation_reason';

    public function authorize(): bool
    {
        // Only the secretariat reaches the route (permission to process trips)
        return true;
    }

    public function rules(): array
    {
        return [];
    }

    /** The reason the cancelled trip keeps: the filled-in one, otherwise the one it has. */
    public function reasonFor(BusinessTrip $trip): ?string
    {
        return $this->filled(self::REASON) ? $this->input(self::REASON) : $trip->cancellation_reason;
    }
}
