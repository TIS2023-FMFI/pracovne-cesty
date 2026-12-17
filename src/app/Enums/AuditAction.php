<?php

namespace App\Enums;

enum AuditAction: string
{
    case CREATED = 'created';
    case CHANGED = 'changed';
    case DELETED = 'deleted';
}
