<?php

namespace App\Http\Requests\Trips;

use App\Enums\UserType;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Rules\UnusedTripIdentifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The secretariat confirms a trip: the identifier from SOFIA, and for a traveller outside the staff the number
 * that links them to Pritomnost.
 */
class ConfirmTripRequest extends FormRequest
{
    private const IDENTIFIER = 'sofia_id';

    private const ATTENDANCE_NUMBER = 'dochadzka_id';

    public function authorize(): bool
    {
        // Only the secretariat reaches the route (permission to process trips)
        return true;
    }

    public function rules(): array
    {
        $rules = [self::IDENTIFIER => ['required', 'string', 'max:40', new UnusedTripIdentifier($this->trip())]];

        // Travellers outside the staff are linked to Pritomnost by a number the secretariat types in;
        // a number Pritomnost does not know would leave their absences unwritten.
        // Optional: externists and many students are not in Pritomnost at all (until stage 2 pairs accounts).
        if ($this->linksAttendanceAccount()) {
            $rules[self::ATTENDANCE_NUMBER] = ['nullable', 'int', Rule::exists(PritomnostUser::class, 'personal_id')];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'dochadzka_id.exists' => __('Osobné číslo :input v Dochádzke neexistuje. Ak cestujúci v Dochádzke nie je, nechajte pole prázdne.'),
        ];
    }

    public function identifier(): string
    {
        return $this->validated(self::IDENTIFIER);
    }

    /** Whether the secretariat types the Pritomnost number of the traveller (everybody but the staff). */
    public function linksAttendanceAccount(): bool
    {
        return $this->trip()->user->user_type !== UserType::EMPLOYEE;
    }

    /** The typed Pritomnost number, null when the traveller is not in Pritomnost. */
    public function attendanceNumber(): ?string
    {
        return $this->validated(self::ATTENDANCE_NUMBER);
    }

    private function trip(): BusinessTrip
    {
        return $this->route('trip');
    }
}
