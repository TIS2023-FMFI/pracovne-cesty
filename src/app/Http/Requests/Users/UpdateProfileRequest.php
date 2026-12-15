<?php

namespace App\Http\Requests\Users;

use App\Enums\SppStatus;
use App\Models\SppSymbol;
use App\Models\Transport;
use App\Models\User;
use Illuminate\Validation\Rule;

/** A person changes their own data and what their new trips start with. */
class UpdateProfileRequest extends PersonalDataRequest
{
    public function person(): User
    {
        return $this->user();
    }

    public function rules(): array
    {
        return $this->personalDataRules() + $this->tripPreferenceRules();
    }

    public function messages(): array
    {
        return ['date_format' => 'Zadajte čas v tvare hodiny:minúty, napr. 08:00.'];
    }

    /** @return array<string, mixed> columns of TripPreferences */
    public function tripPreferences(): array
    {
        return $this->safe()->only(array_keys($this->tripPreferenceRules()));
    }

    private function tripPreferenceRules(): array
    {
        return [
            'place_start' => 'nullable|string|max:200',
            'place_end' => 'nullable|string|max:200',
            'time_start' => 'nullable|date_format:H:i',
            'time_end' => 'nullable|date_format:H:i',
            'transport_id' => ['nullable', 'integer', Rule::exists(Transport::class, 'id')->where('user_visible', 1)],
            'spp_symbol_id' => ['nullable', 'integer', Rule::exists(SppSymbol::class, 'id')->where('status', SppStatus::ACTIVE->value)],
        ];
    }
}
