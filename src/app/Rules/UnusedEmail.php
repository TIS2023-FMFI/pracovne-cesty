<?php

namespace App\Rules;

use App\Models\PritomnostUser;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The e-mail of a person belongs to no other account here nor to anybody else in Pritomnost, whose owner
 * could not log in to Cesty any more. An e-mail that stays as it was is not judged.
 */
final class UnusedEmail implements ValidationRule
{
    public const MESSAGE = 'Tento e-mail už má iný účet.';

    /** @param  mixed  $newPersonalNumber  the number the same form links the person to, if it does */
    public function __construct(private readonly User $person, private readonly mixed $newPersonalNumber = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strtolower($value) === mb_strtolower((string) $this->person->email)) {
            return;
        }

        if (User::where('email', $value)->whereKeyNot($this->person->id)->exists() || $this->belongsToSomebodyInPritomnost($value)) {
            $fail(__(self::MESSAGE));
        }
    }

    private function belongsToSomebodyInPritomnost(string $email): bool
    {
        $owner = PritomnostUser::where('email', $email)->first();

        return $owner !== null && ! $owner->is($this->person->pritomnostUser) && $owner->personal_id !== $this->newPersonalNumber;
    }
}
