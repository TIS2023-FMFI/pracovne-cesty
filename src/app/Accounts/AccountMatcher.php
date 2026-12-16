<?php

namespace App\Accounts;

use App\Enums\AccountMatchReason;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Finds the account of a person from Pritomnost. People change their e-mail in Pritomnost without any check, so the
 * same e-mail alone proves nothing: without the other conditions somebody could take over the account of another person.
 */
final class AccountMatcher
{
    public function accountOf(PritomnostUser $person): AccountMatch
    {
        // Without a number the search would find everybody who has none
        if (blank($person->personal_id)) {
            return new AccountMatch(AccountMatchReason::NO_NUMBER, $person);
        }

        $linked = User::where('personal_id', $person->personal_id)->orderByDesc('status')->first();
        if ($linked !== null) {
            return new AccountMatch(AccountMatchReason::LINKED, $person, $linked);
        }

        $sameEmail = User::where('email', $person->email)->first();
        if ($sameEmail !== null) {
            return new AccountMatch($this->judge($sameEmail, $person), $person, $sameEmail);
        }

        $sameUsername = User::where('username', $person->username)->first();
        if ($sameUsername !== null) {
            return new AccountMatch(AccountMatchReason::USERNAME_TAKEN, $person, $sameUsername);
        }

        return $this->seemingAccountOf($person) ?? new AccountMatch(AccountMatchReason::NOBODY, $person);
    }

    /** An account that may be theirs although the login data differ: a second one must not be created beside it. */
    private function seemingAccountOf(PritomnostUser $person): ?AccountMatch
    {
        $free = fn (User $account) => ! $this->belongsToSomebodyElse($account);
        $sameNumber = User::where('personal_id_dochadzka', $person->personal_id)->get()->first($free);
        if ($sameNumber !== null) {
            return new AccountMatch(AccountMatchReason::ATTENDANCE_NUMBER, $person, $sameNumber);
        }

        $sameName = User::all()->first(static fn (User $account) => self::haveSameName($account, $person) && $free($account));

        return $sameName === null ? null : new AccountMatch(AccountMatchReason::SAME_NAME, $person, $sameName);
    }

    /** Whether the account with the e-mail of the person is surely theirs. */
    public function judge(User $account, PritomnostUser $person): AccountMatchReason
    {
        return match (true) {
            ! self::haveSameSurname($account, $person) => AccountMatchReason::OTHER_SURNAME,
            ! $account->isActive() => AccountMatchReason::DEACTIVATED,
            $account->accessRoles()->isNotEmpty() => AccountMatchReason::HAS_ROLE,
            $this->belongsToSomebodyElse($account) => AccountMatchReason::LINKED_TO_OTHER,
            default => AccountMatchReason::SAME_PERSON,
        };
    }

    /** Regardless of the case and the diacritics. */
    public static function haveSameSurname(User $account, PritomnostUser $person): bool
    {
        return self::plain($account->last_name) === self::plain($person->surname);
    }

    public static function haveSameName(User $account, PritomnostUser $person): bool
    {
        return self::haveSameSurname($account, $person) && self::plain($account->first_name) === self::plain($person->name);
    }

    /** A disabled record does not count: a doctoral student who became an employee has a new one. */
    private function belongsToSomebodyElse(User $account): bool
    {
        $linkedTo = $account->pritomnostUser;

        return $linkedTo !== null && ! $linkedTo->isDisabled();
    }

    private static function plain(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }
}
