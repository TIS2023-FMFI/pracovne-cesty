<?php

namespace App\Accounts;

use App\Enums\AccountMatchReason;
use App\Enums\PritomnostUserStatus;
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
        $linked = User::where('personal_id', $person->personal_id)->orderByDesc('status')->first();
        if ($linked !== null) {
            return new AccountMatch(AccountMatchReason::LINKED, $linked);
        }

        $sameEmail = User::where('email', $person->email)->first();
        if ($sameEmail !== null) {
            return new AccountMatch($this->judge($sameEmail, $person), $sameEmail);
        }

        $sameUsername = User::where('username', $person->username)->first();

        return $sameUsername === null
            ? new AccountMatch(AccountMatchReason::NOBODY)
            : new AccountMatch(AccountMatchReason::USERNAME_TAKEN, $sameUsername);
    }

    private function judge(User $account, PritomnostUser $person): AccountMatchReason
    {
        return match (true) {
            self::plain($account->last_name) !== self::plain($person->surname) => AccountMatchReason::OTHER_SURNAME,
            ! $account->isActive() => AccountMatchReason::DEACTIVATED,
            $account->accessRoles()->isNotEmpty() => AccountMatchReason::HAS_ROLE,
            $this->belongsToSomebodyElse($account) => AccountMatchReason::LINKED_TO_OTHER,
            default => AccountMatchReason::SAME_PERSON,
        };
    }

    /** A disabled record does not count: a doctoral student who became an employee has a new one. */
    private function belongsToSomebodyElse(User $account): bool
    {
        $linkedTo = $account->pritomnostUser;

        return $linkedTo !== null && $linkedTo->status !== PritomnostUserStatus::DISABLED;
    }

    private static function plain(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }
}
