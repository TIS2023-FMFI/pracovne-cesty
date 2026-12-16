<?php

namespace App\Http\Requests\Users;

use App\Enums\UserType;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Rules\EmailAddress;
use App\Rules\UnusedEmail;
use App\Services\PritomnostGateway;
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
                : [...EmailAddress::rules(), new UnusedEmail($this->person())],
            'user_type' => ['required', Rule::enum(UserType::class), ...$this->typesRefused()],
            // The staff is found in Pritomnost by their own personal number
            self::ATTENDANCE_NUMBER => ['exclude_if:user_type,'.UserType::EMPLOYEE->value,
                $this->leavesTheStaffOfPritomnost() ? 'required' : 'nullable', 'integer',
                Rule::exists(PritomnostUser::class, 'personal_id')],
        ];
    }

    public function messages(): array
    {
        return [
            self::ATTENDANCE_NUMBER.'.exists' => __('Osobné číslo :input v Dochádzke neexistuje. Ak človek v Dochádzke nie je, nechajte pole prázdne.'),
            self::ATTENDANCE_NUMBER.'.required' => __('Vyplňte osobné číslo v Dochádzke, inak by sa neprítomnosti tohto človeka prestali zapisovať.'),
            'user_type.not_in' => __('Tento účet má len pridelené číslo, nie osobné číslo zamestnanca. Zamestnanec sa do Pracovných ciest prihlási účtom z Prítomnosti.'),
        ];
    }

    /** A number handed out by the application may be the number of somebody else in Pritomnost, where the staff is looked up by it. */
    private function typesRefused(): array
    {
        return $this->person()->user_type !== UserType::EMPLOYEE && PritomnostGateway::isHandedOut($this->person()->personal_id)
            ? [Rule::notIn([UserType::EMPLOYEE->value])]
            : [];
    }

    /** Without the number the absences already written for the trips of the person could not be moved or removed. */
    private function leavesTheStaffOfPritomnost(): bool
    {
        return $this->person()->user_type === UserType::EMPLOYEE && $this->person()->pritomnostUser !== null;
    }

    /** @return array<string, mixed> columns of the person */
    public function card(): array
    {
        return $this->personalData() + $this->safe()->only(['email', 'user_type', self::ATTENDANCE_NUMBER]);
    }
}
