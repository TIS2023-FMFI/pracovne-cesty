<?php

namespace App\Http\Requests\Users;

use App\Rules\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The new password chosen through a reset link.
 */
class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The guest middleware and the throttle of the route decide; the token is checked by the broker
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => 'required|string',
            'email' => EmailAddress::rules(),
            'password' => 'required|string|min:8|confirmed',
        ];
    }
}
