<?php

namespace App\Accounts;

use App\Enums\AccountMatchReason;
use App\Enums\LoginOutcome;
use App\Enums\UserStatus;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Services\PritomnostGateway;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Logs a person in (Application Service). Who is in Pritomnost uses the username and the password kept there, everybody
 * else those kept here. Nothing is created, linked or told before the password is right.
 */
final readonly class Login
{
    public function __construct(
        private AccountMatcher $matcher,
        private AccountLinking $linking,
        private PritomnostGateway $pritomnost,
    ) {}

    /** @param  bool  $remember  keep the person logged in on this device (config auth.guards.web.remember) */
    public function attempt(string $username, string $password, bool $remember): LoginOutcome
    {
        $person = PritomnostUser::where('username', $username)->first();

        // With a wrong password the username may still be of somebody whose account is only here
        return $person !== null && password_verify($password, $person->password)
            ? $this->withPritomnost($person, $remember)
            : $this->withAccountHere($username, $password, $remember);
    }

    private function withPritomnost(PritomnostUser $person, bool $remember): LoginOutcome
    {
        if ($person->isDisabled()) {
            return LoginOutcome::REFUSED;
        }

        $match = $this->matcher->accountOf($person);
        $account = match ($match->reason) {
            AccountMatchReason::LINKED => $match->account,
            AccountMatchReason::SAME_PERSON => $this->linked($match->account, $person),
            AccountMatchReason::NOBODY => $this->linking->createFor($person),
            default => null,
        };

        if ($account === null) {
            Log::warning('Pritomnost user was not logged in, the account needs linking', [
                'pritomnost_user_id' => $person->id, 'account_id' => $match->account?->id, 'reason' => $match->reason->value,
            ]);

            return LoginOutcome::NEEDS_LINKING;
        }
        if (! $account->isActive()) {
            return LoginOutcome::REFUSED;
        }

        self::takeOverData($account, $person);
        Auth::login($account, $remember);

        return LoginOutcome::LOGGED_IN;
    }

    private function withAccountHere(string $username, string $password, bool $remember): LoginOutcome
    {
        $account = User::where('username', $username)->where('status', UserStatus::ACTIVE)->first();
        if ($account === null) {
            return LoginOutcome::REFUSED;
        }
        if ($this->pritomnost->knows($account)) {
            return password_verify($password, $account->password) ? LoginOutcome::USE_PRITOMNOST : LoginOutcome::REFUSED;
        }

        return Auth::attempt(['username' => $username, 'password' => $password], $remember) ? LoginOutcome::LOGGED_IN : LoginOutcome::REFUSED;
    }

    private function linked(User $account, PritomnostUser $person): User
    {
        $this->linking->link($account, $person);

        return $account;
    }

    /** The name, the username and the e-mail are changed only in Pritomnost. One that another account has is left as it was. */
    private static function takeOverData(User $account, PritomnostUser $person): void
    {
        $unique = ['username' => $person->username, 'email' => $person->email];
        foreach ($unique as $column => $value) {
            if (User::where($column, $value)->whereKeyNot($account->id)->exists()) {
                Log::warning('Data from Pritomnost were not taken over, another account has them', ['account_id' => $account->id, 'column' => $column]);
                unset($unique[$column]);
            }
        }

        $account->update($unique + ['first_name' => $person->name, 'last_name' => $person->surname, 'last_login' => $person->last_login]);
    }
}
