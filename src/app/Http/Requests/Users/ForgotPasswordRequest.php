<?php

namespace App\Http\Requests\Users;

use App\Rules\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request for a password reset link.
 */
class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The guest middleware and the throttle of the route decide
        return true;
    }

    public function rules(): array
    {
        return ['email' => EmailAddress::rules()];
    }
}
