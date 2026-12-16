<?php

namespace App\Accounts;

use App\Enums\AccountMatchReason;
use App\Models\PritomnostUser;
use App\Models\User;

/** A person from Pritomnost, the account found for them (null when there is none) and why. */
final readonly class AccountMatch
{
    public function __construct(public AccountMatchReason $reason, public PritomnostUser $person, public ?User $account = null) {}
}
