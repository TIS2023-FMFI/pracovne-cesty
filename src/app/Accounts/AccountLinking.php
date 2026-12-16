<?php

namespace App\Accounts;

use App\Enums\AccountOperationType;
use App\Enums\UserType;
use App\Models\AccountOperation;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Links accounts to people in Pritomnost; every step keeps what was there before, so that it can be taken back. */
final class AccountLinking
{
    /** What the link and the logins after it change on the account. The old password stays there unused. */
    private const CHANGED_BY_LINK = ['personal_id', 'user_type', 'username', 'email', 'first_name', 'last_name'];

    public function link(User $account, PritomnostUser $person): AccountOperation
    {
        return DB::transaction(static function () use ($account, $person) {
            $operation = AccountOperation::create([
                'type' => AccountOperationType::LINK,
                'account_id' => $account->id,
                'details' => ['before' => array_intersect_key($account->getAttributes(), array_flip(self::CHANGED_BY_LINK))],
            ]);
            $account->update(['personal_id' => $person->personal_id, 'user_type' => UserType::ofPersonalNumber($person->personal_id)]);

            return $operation;
        });
    }

    public function undo(AccountOperation $operation): void
    {
        $operation->account->update($operation->details['before']);
    }
}
