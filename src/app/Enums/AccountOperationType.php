<?php

namespace App\Enums;

enum AccountOperationType: string
{
    case LINK = 'link';
    case MERGE = 'merge';
    /** Written by the migration that cleared the shared numbers; its rollback takes it back. */
    case CLEAR_PLACEHOLDERS = 'clear-placeholders';
}
