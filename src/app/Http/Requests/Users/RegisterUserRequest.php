<?php

namespace App\Http\Requests\Users;

use App\Enums\UserType;
use App\Models\InvitationLink;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

/**
 * The registration form of an invited person. The invitation link (the token) is the only authorisation;
 * the e-mail address is the one of the invitation, never the posted one.
 */
class RegisterUserRequest extends FormRequest
{
    private ?InvitationLink $invitation = null;

    /** The holder of a valid invitation link, or nobody. */
    public function authorize(): bool
    {
        return $this->invitation() !== null;
    }

    protected function failedAuthorization(): never
    {
        throw new HttpResponseException(response()->view('users.invitation-invalid', [], 403));
    }

    public function invitation(): ?InvitationLink
    {
        return $this->invitation ??= InvitationLink::findValid($this->input('token'));
    }

    /**
     * An address that already has an account is the only complaint, whatever else is wrong with the form.
     */
    protected function getValidatorInstance(): Validator
    {
        if (User::where('email', $this->invitation()->email)->exists()) {
            throw ValidationException::withMessages(['email' => __('Pole e-mail už bolo zaregistrované.')]);
        }
        if (PritomnostUser::withEmailLogsIn($this->invitation()->email)) {
            throw ValidationException::withMessages(['email' => __('Máte účet v Prítomnosti. Registrácia netreba, prihláste sa menom a heslom z Prítomnosti.')]);
        }

        return parent::getValidatorInstance();
    }

    public function rules(): array
    {
        $validUserTypes = implode(',', [UserType::EXTERN->value, UserType::STUDENT->value]);

        return [
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'username' => 'required|string|max:255|unique:users,username|unique:\App\Models\PritomnostUser,username',
            'password' => 'required|string|min:8|max:255|confirmed',
            'user_types' => 'required|in:'.$validUserTypes,
        ];
    }

    public function messages(): array
    {
        return [
            'required' => __('Pole :attribute je povinné.'),
            'string' => __('Pole :attribute musí byť reťazec.'),
            'max' => __('Pole :attribute môže mať maximálne :max znakov.'),
            'email' => __('Pole :attribute musí byť platná e-mailová adresa.'),
            'unique' => __('Pole :attribute už bolo zaregistrované.'),
            'confirmed' => __('Potvrdenie :attribute sa nezhoduje.'),
            'min' => __('Pole :attribute musí obsahovať aspoň :min znakov.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => __('meno'),
            'last_name' => __('priezvisko'),
            'email' => __('e-mail'),
            'password' => __('heslo'),
            'username' => __('prihlasovacie meno'),
        ];
    }
}
