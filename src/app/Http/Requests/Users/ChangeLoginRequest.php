<?php

namespace App\Http\Requests\Users;

use App\Rules\EmailAddress;
use App\Rules\UnusedEmail;
use App\Services\PritomnostGateway;
use Illuminate\Foundation\Http\FormRequest;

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
            'email' => [...EmailAddress::rules(), new UnusedEmail($this->user())],
            'password' => 'nullable|string|min:8|max:255|confirmed',
        ];
    }

    public function messages(): array
    {
        return [
            'current_password' => __('Súčasné heslo nie je správne.'),
            'password.confirmed' => __('Nové heslo a jeho zopakovanie sa nezhodujú.'),
            'password.min' => __('Heslo musí mať aspoň :min znakov.'),
        ];
    }

    public function attributes(): array
    {
        return ['current_password' => __('súčasné heslo'), 'email' => __('e-mail'), 'password' => __('nové heslo')];
    }

    /** Null when the password stays. */
    public function newPassword(): ?string
    {
        return $this->validated('password');
    }
}
