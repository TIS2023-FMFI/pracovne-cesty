<?php

namespace App\Http\Requests\Trips;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A note to the secretariat about the trip; it replaces the previous one.
 */
class AddTripNoteRequest extends FormRequest
{
    private const NOTE = 'note';

    public function authorize(): bool
    {
        // The role middleware and the trip policy of the route decide
        return true;
    }

    public function rules(): array
    {
        return [self::NOTE => 'required|string|max:5000'];
    }

    public function note(): string
    {
        return $this->validated(self::NOTE);
    }
}
