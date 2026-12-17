<?php

namespace App\Accounts;

use App\Enums\AccountOperationType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\AccountOperation;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Links accounts to people in Pritomnost; every step keeps what was there before, so that it can be taken back. */
final class AccountLinking
{
    /** What the link and the logins after it change on the account. The old password stays there unused. */
    private const CHANGED_BY_LINK = ['personal_id', 'user_type', 'username', 'email', 'first_name', 'last_name'];

    private const UNIQUE = ['username', 'email'];

    public function link(User $account, PritomnostUser $person): AccountOperation
    {
        return DB::transaction(static function () use ($account, $person) {
            $operation = AccountOperation::create([
                'type' => AccountOperationType::LINK,
                'account_id' => $account->id,
                'details' => ['before' => array_intersect_key($account->getAttributes(), array_flip(self::CHANGED_BY_LINK))],
            ]);
            $account->update(['personal_id' => $person->personal_id, 'user_type' => UserType::ofPersonalNumber($person->personal_id)]);
            $account->setRelation('pritomnostUser', $person);

            return $operation;
        });
    }

    /** @return User|null null when another account got the same username or e-mail in the meantime */
    public function createFor(PritomnostUser $person): ?User
    {
        try {
            return User::create(self::dataOfNewAccount($person));
        } catch (UniqueConstraintViolationException) {
            // The same person logging in twice at once has created it already
            return User::where('personal_id', $person->personal_id)->first();
        }
    }

    /** @return array<string, mixed> */
    private static function dataOfNewAccount(PritomnostUser $person): array
    {
        return [
            'personal_id' => $person->personal_id,
            'user_type' => UserType::ofPersonalNumber($person->personal_id),
            'username' => $person->username,
            // Never used: the password is checked in Pritomnost
            'password' => Hash::make(Str::random(40)),
            'first_name' => $person->name,
            'last_name' => $person->surname,
            'email' => $person->email,
            'status' => UserStatus::ACTIVE,
        ];
    }

    /** @return list<string> the columns left as they are, because another account has the former value by now */
    public function undo(AccountOperation $operation): array
    {
        $before = $operation->details['before'];
        $taken = array_values(array_filter(self::UNIQUE, static fn (string $column) => User::where($column, $before[$column])->whereKeyNot($operation->account_id)->exists()));
        $operation->account->update(array_diff_key($before, array_flip($taken)));

        return $taken;
    }
}
