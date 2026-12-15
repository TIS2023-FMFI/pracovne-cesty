<?php

namespace App\Http\Requests\Users;

use App\Enums\UserType;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Rules\EmailAddress;
use Illuminate\Validation\Rule;

/** The secretariat changes the card of a person: their data, e-mail, type and link to Pritomnost. */
class UpdatePersonRequest extends PersonalDataRequest
{
    private const ATTENDANCE_NUMBER = 'personal_id_dochadzka';

    public function person(): User
    {
        return $this->route('person');
    }

    public function rules(): array
    {
        return $this->personalDataRules() + [
            'email' => $this->isKeptByPritomnost()
                ? 'exclude'
                : [...EmailAddress::rules(), Rule::unique(User::class, 'email')->ignore($this->person())],
            'user_type' => ['required', Rule::enum(UserType::class)],
            // The staff is found in Pritomnost by their own personal number
            self::ATTENDANCE_NUMBER => ['exclude_if:user_type,'.UserType::EMPLOYEE->value, 'nullable', 'integer',
                Rule::exists(PritomnostUser::class, 'personal_id')],
        ];
    }

    public function messages(): array
    {
        return [
            self::ATTENDANCE_NUMBER.'.exists' => 'Osobné číslo :input v Dochádzke neexistuje. Ak človek v Dochádzke nie je, nechajte pole prázdne.',
            'email.unique' => 'Tento e-mail už má iný účet.',
        ];
    }

    /** @return array<string, mixed> columns of the person */
    public function card(): array
    {
        return $this->personalData() + $this->safe()->only(['email', 'user_type', self::ATTENDANCE_NUMBER]);
    }
}
