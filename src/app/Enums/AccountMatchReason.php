<?php

namespace App\Enums;

/** Why an account here is, or is not surely, the account of a person from Pritomnost. */
enum AccountMatchReason: string
{
    case LINKED = 'linked';
    case SAME_PERSON = 'same e-mail and surname';
    case ATTENDANCE_NUMBER = 'attendance number and surname';
    case NOBODY = 'no account';
    case OTHER_SURNAME = 'same e-mail, another surname';
    case DEACTIVATED = 'same e-mail, the account is deactivated';
    case HAS_ROLE = 'same e-mail, the account has a role';
    case LINKED_TO_OTHER = 'same e-mail, the account is linked to another person';
    case USERNAME_TAKEN = 'the username belongs to another account';
    case NUMBER_OF_OTHER_SURNAME = 'attendance number, another surname';
    case NUMBER_TAKEN = 'the person belongs to more accounts';
    case SAME_NAME = 'only the same name';
    case DISABLED_THERE = 'disabled in Pritomnost, linking would end their login';
    case NO_NUMBER = 'no personal number in Pritomnost';
    case LINKED_OTHER_SURNAME = 'linked, but another surname';

    /** Whether the account may be linked without anybody looking at it. */
    public function isCertain(): bool
    {
        return $this === self::SAME_PERSON || $this === self::ATTENDANCE_NUMBER;
    }
}
