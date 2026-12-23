<?php

namespace App\Services;

use App\Models\User;

/**
 * The personal data of a person in relation to their trips: a trip only shows them, and asks for what it needs
 * and the profile does not have yet. What is filled in changes only in the profile or on the card of the person.
 */
final class UserProfile
{
    private const DEPARTMENT = 'department';

    private const ADDRESS = 'address';

    /** @return list<string> the columns a trip needs and the profile lacks, which the trip form asks for */
    public static function missingForTrip(User $traveller): array
    {
        $needed = $traveller->user_type->givesAddress() ? [self::DEPARTMENT, self::ADDRESS] : [self::DEPARTMENT];

        return array_values(array_filter($needed, static fn (string $column) => blank($traveller->{$column})));
    }

    /**
     * Saves what the trip form asked for; a value the profile has in the meantime stays.
     *
     * @param  array<string, mixed>  $data  column => value
     */
    public static function fillIn(User $traveller, array $data): void
    {
        $traveller->update(array_filter($data,
            static fn (mixed $value, string $column) => blank($traveller->{$column}) && filled($value),
            ARRAY_FILTER_USE_BOTH));
    }
}
