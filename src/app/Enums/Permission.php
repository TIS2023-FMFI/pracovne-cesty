<?php

namespace App\Enums;

/**
 * What a person may do beyond their own trips. Each case is a Gate (AuthServiceProvider), so routes, policies and
 * templates ask "may they process trips?" and never "which role do they have?".
 */
enum Permission: string
{
    /** See everybody's trips with all their data, receipts and documents, without changing them. */
    case VIEW_ALL_TRIPS = 'view-all-trips';

    /** Confirm, cancel, close and correct any trip, and plan one for somebody else. */
    case PROCESS_TRIPS = 'process-trips';

    /** Invite people, activate and deactivate their accounts. */
    case MANAGE_PEOPLE = 'manage-people';

    /** SPP symbols and the settings of the documents. */
    case MANAGE_SETTINGS = 'manage-settings';

    case ASSIGN_ROLES = 'assign-roles';
}
