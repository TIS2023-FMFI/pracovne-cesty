<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The login form; anybody may submit it.
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route is open to guests; the credentials decide
        return true;
    }

    public function rules(): array
    {
        return ['username' => 'required|string', 'password' => 'required|string'];
    }
}
