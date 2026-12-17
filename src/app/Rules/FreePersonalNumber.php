<?php

namespace App\Rules;

use App\Models\PritomnostUser;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The personal number links the account to Pritomnost: somebody there must have it and no other account here. One that stays is not judged. */
final class FreePersonalNumber implements ValidationRule
{
    public function __construct(private readonly User $person) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ((string) $value === $this->person->personal_id) {
            return;
        }
        if (PritomnostUser::where('personal_id', $value)->doesntExist()) {
            $fail(__('Osobné číslo :input v Prítomnosti neexistuje. Ak človek v Prítomnosti nie je, nechajte pole prázdne.', ['input' => $value]));
        } elseif (User::where('personal_id', $value)->whereKeyNot($this->person->id)->exists()) {
            $fail(__('Osobné číslo :input už má iný účet.', ['input' => $value]));
        }
    }
}
