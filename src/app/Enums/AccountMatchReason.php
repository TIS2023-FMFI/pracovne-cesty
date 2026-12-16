<?php

namespace App\Enums;

/** Why an account here is, or is not surely, the account of a person from Pritomnost. */
enum AccountMatchReason: string
{
    case LINKED = 'linked';
    case SAME_PERSON = 'same e-mail and surname';
    case NOBODY = 'no account';
    case OTHER_SURNAME = 'same e-mail, another surname';
    case DEACTIVATED = 'the account is deactivated';
    case HAS_ROLE = 'the account has a role';
    case LINKED_TO_OTHER = 'the account is linked to another person';
    case USERNAME_TAKEN = 'the username belongs to another account';
}
