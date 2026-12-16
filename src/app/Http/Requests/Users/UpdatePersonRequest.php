<?php

namespace App\Http\Requests\Users;

use App\Enums\UserType;
use App\Models\User;
use App\Rules\EmailAddress;
use App\Rules\FreePersonalNumber;
use App\Rules\UnusedEmail;
use Illuminate\Validation\Rule;

/** The secretariat changes the card of a person: their data, e-mail, type and link to Pritomnost. */
class UpdatePersonRequest extends PersonalDataRequest
{
    private const PERSONAL_NUMBER = 'personal_id';

    public function person(): User
    {
        return $this->route('person');
    }

    public function rules(): array
    {
        return $this->personalDataRules() + [
            'email' => $this->isKeptByPritomnost()
                ? 'exclude'
                : [...EmailAddress::rules(), new UnusedEmail($this->person(), $this->input(self::PERSONAL_NUMBER))],
            'user_type' => ['required', Rule::enum(UserType::class)],
            // Without the number the person could not log in with Pritomnost any more nor would their absences be written
            self::PERSONAL_NUMBER => [$this->isKeptByPritomnost() ? 'required' : 'nullable', 'bail', 'integer', new FreePersonalNumber($this->person())],
        ];
    }

    public function messages(): array
    {
        return [self::PERSONAL_NUMBER.'.required' => __('Vyplňte osobné číslo v Prítomnosti, inak by sa človek nemohol prihlásiť a jeho neprítomnosti by sa prestali zapisovať.')];
    }

    /** @return array<string, mixed> columns of the person */
    public function card(): array
    {
        return $this->personalData() + $this->safe()->only(['email', 'user_type', self::PERSONAL_NUMBER]);
    }
}
