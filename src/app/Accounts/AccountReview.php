<?php

namespace App\Accounts;

use App\Enums\AccountMatchReason;
use App\Models\AccountOperation;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Support\Collection;

/** Goes through all accounts and finds the person in Pritomnost each belongs to; changes nothing. */
final readonly class AccountReview
{
    public function __construct(private AccountMatcher $matcher) {}

    /** @return Collection<int, AccountMatch> the accounts to link and those somebody has to look at, by account */
    public function matches(): Collection
    {
        $people = PritomnostUser::whereNotNull('personal_id')->where('personal_id', '!=', '')->get();
        // A merged account stays deactivated beside the one it went to; only taking the merge back returns it
        $accounts = User::whereNotIn('id', AccountOperation::mergedAwayAccountIds())->orderBy('id')->get();
        $peopleByNumber = $people->keyBy('personal_id');
        // How many accounts already claim the person, by the link or by the number typed by the secretariat
        $claims = $accounts->map(static fn (User $account) => $peopleByNumber->has($account->personal_id) ? $account->personal_id : $account->personal_id_dochadzka)
            ->filter()->countBy();

        return $accounts->map(fn (User $account) => $this->matchOf($account, $people, $peopleByNumber, $claims))
            ->filter()->map(self::unlessItEndsTheirLogin(...))->values();
    }

    /** Who still logs in here would lose the access by a link to a disabled record; somebody has to decide that. */
    private static function unlessItEndsTheirLogin(AccountMatch $match): AccountMatch
    {
        return $match->reason->isCertain() && $match->person->isDisabled() && $match->account->isActive()
            ? new AccountMatch(AccountMatchReason::DISABLED_THERE, $match->person, $match->account)
            : $match;
    }

    private function matchOf(User $account, Collection $people, Collection $peopleByNumber, Collection $claims): ?AccountMatch
    {
        if ($linked = $peopleByNumber->get($account->personal_id)) {
            return AccountMatcher::haveSameSurname($account, $linked) ? null : new AccountMatch(AccountMatchReason::LINKED_OTHER_SURNAME, $linked, $account);
        }

        if ($numbered = $peopleByNumber->get($account->personal_id_dochadzka)) {
            return new AccountMatch(match (true) {
                $claims[$numbered->personal_id] > 1 => AccountMatchReason::NUMBER_TAKEN,
                ! AccountMatcher::haveSameSurname($account, $numbered) => AccountMatchReason::NUMBER_OF_OTHER_SURNAME,
                default => AccountMatchReason::ATTENDANCE_NUMBER,
            }, $numbered, $account);
        }

        if ($sameEmail = $people->first(static fn (PritomnostUser $person) => mb_strtolower($person->email) === mb_strtolower($account->email))) {
            return new AccountMatch($claims->has($sameEmail->personal_id) ? AccountMatchReason::NUMBER_TAKEN : $this->matcher->judge($account, $sameEmail), $sameEmail, $account);
        }

        $sameName = $people->first(static fn (PritomnostUser $person) => AccountMatcher::haveSameName($account, $person));

        return $sameName === null ? null : new AccountMatch(AccountMatchReason::SAME_NAME, $sameName, $account);
    }
}
