<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/** Who may change the account of another person. */
class UserPolicy
{
    /**
     * The account of somebody who assigns roles belongs to those who assign roles as well: whoever changes its
     * e-mail may have its password reset, and would get the role with it.
     */
    public function manage(User $user, User $person): bool
    {
        return $user->can(Permission::MANAGE_PEOPLE)
            && ($user->can(Permission::ASSIGN_ROLES) || ! $person->can(Permission::ASSIGN_ROLES));
    }
}
