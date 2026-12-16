<?php

namespace App\Accounts;

use App\Enums\AccountMatchReason;
use App\Models\User;

/** The account found for a person from Pritomnost and why; the account is null when there is none. */
final readonly class AccountMatch
{
    public function __construct(public AccountMatchReason $reason, public ?User $account = null) {}
}
