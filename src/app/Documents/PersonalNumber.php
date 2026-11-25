<?php

namespace App\Documents;

use App\Enums\UserType;
use App\Models\BusinessTrip;
use App\Models\User;
use App\Support\DocumentSettings;

/**
 * The "Osobné číslo" of the trip form (1.6.7, Policy). Employees have their own; students with doctoral students
 * and external people share the numbers kept in the document settings. The secretariat may type another one for
 * a single trip. It is not the link with Pritomnost (users.personal_id), which the form never changes.
 */
final class PersonalNumber
{
    public const MAX_LENGTH = 10;

    public static function usualFor(User $traveller, DocumentSettings $settings): string
    {
        return match ($traveller->user_type) {
            UserType::PHD_STUDENT, UserType::STUDENT => $settings->value('personal_number_student'),
            UserType::EXTERN => $settings->value('personal_number_extern'),
            UserType::EMPLOYEE, UserType::ADMIN => $traveller->personal_id ?? '',
        };
    }

    public static function on(BusinessTrip $trip, DocumentSettings $settings): string
    {
        return $trip->personal_number ?? self::usualFor($trip->user, $settings);
    }

    /** What to keep with the trip: nothing when the field is empty or holds the usual number. */
    public static function overrideFrom(?string $typed, User $traveller, DocumentSettings $settings): ?string
    {
        return $typed === null || $typed === self::usualFor($traveller, $settings) ? null : $typed;
    }
}
