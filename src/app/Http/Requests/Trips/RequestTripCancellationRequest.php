<?php

namespace App\Http\Requests\Trips;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The traveller asks the secretariat to cancel the trip, giving the reason.
 */
class RequestTripCancellationRequest extends FormRequest
{
    private const REASON = 'cancellation_reason';

    public function authorize(): bool
    {
        // The role middleware and the trip policy of the route decide
        return true;
    }

    public function rules(): array
    {
        return [self::REASON => 'required|string|max:1000'];
    }

    public function reason(): string
    {
        return $this->validated(self::REASON);
    }
}
