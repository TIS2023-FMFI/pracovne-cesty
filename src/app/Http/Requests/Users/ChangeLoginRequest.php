<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Rules\EmailAddress;
use App\Services\PritomnostGateway;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A person changes their e-mail or password, proving themself by the current password: the e-mail is where a
 * forgotten password is reset. An account kept by Pritomnost changes both there.
 */
class ChangeLoginRequest extends FormRequest
{
    public function authorize(PritomnostGateway $pritomnost): bool
    {
        return ! $pritomnost->keepsAccountOf($this->user());
    }

    public function rules(): array
    {
        return [
            'current_password' => 'required|string|current_password',
            'email' => [...EmailAddress::rules(), Rule::unique(User::class, 'email')->ignore($this->user())],
            'password' => 'nullable|string|min:8|max:255|confirmed',
        ];
    }

    public function messages(): array
    {
        return [
            'current_password' => 'Súčasné heslo nie je správne.',
            'email.unique' => 'Tento e-mail už má iný účet.',
            'password.confirmed' => 'Nové heslo a jeho zopakovanie sa nezhodujú.',
            'password.min' => 'Heslo musí mať aspoň :min znakov.',
        ];
    }

    public function attributes(): array
    {
        return ['current_password' => 'súčasné heslo', 'email' => 'e-mail', 'password' => 'nové heslo'];
    }

    /** Null when the password stays. */
    public function newPassword(): ?string
    {
        return $this->validated('password');
    }
}
