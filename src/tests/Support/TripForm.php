<?php

namespace Tests\Support;

use App\Models\BusinessTrip;
use App\Models\Country;
use App\Models\SppSymbol;
use App\Models\Transport;
use App\Models\TripPurpose;
use App\Models\User;

/**
 * What a browser sends when the "new trip" form is filled in correctly.
 */
final class TripForm
{
    public const DATETIME_LOCAL_FORMAT = 'Y-m-d\TH:i';

    private const HOME_COUNTRY = 'Slovensko';

    /**
     * A valid submission of a domestic trip for the given traveller; any field can be overridden.
     */
    public static function filledInFor(User $traveller, array $overrides = []): array
    {
        return array_merge([
            'first_name' => $traveller->first_name,
            'last_name' => $traveller->last_name,
            'academic_degrees' => $traveller->academic_degrees,
            'personal_id' => $traveller->personal_id,
            'department' => 'KAI',
            'address' => $traveller->address,
            'iban' => 'SK3112000000198742637541',
            'place_start' => 'Bratislava',
            'place_end' => 'Bratislava',
            'datetime_start' => now()->addDays(30)->setTime(8, 0)->format(self::DATETIME_LOCAL_FORMAT),
            'datetime_end' => now()->addDays(32)->setTime(18, 0)->format(self::DATETIME_LOCAL_FORMAT),
            'transport_id' => Transport::query()->value('id'),
            'place' => 'Košice',
            'institution' => 'Technická univerzita v Košiciach',
            'event_url' => 'https://konferencia.example.org',
            'country_id' => Country::getIdOf(self::HOME_COUNTRY),
            'trip_purpose_id' => TripPurpose::query()->value('id'),
            'spp_symbol_id' => SppSymbol::factory()->active()->create()->id,
        ], $overrides);
    }

    /**
     * What the traveller sends after returning from a confirmed trip: the report with no expenses claimed.
     */
    public static function reportFor(BusinessTrip $trip, array $overrides = []): array
    {
        return array_merge([
            'transport_id' => $trip->transport_id,
            'place_start' => $trip->place_start,
            'place_end' => $trip->place_end,
            'datetime_start' => $trip->datetime_start->format(self::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $trip->datetime_end->format(self::DATETIME_LOCAL_FORMAT),
            'conclusion' => 'Cesta splnila svoj účel.',
            'expense_estimation' => '',
        ], $overrides);
    }

    /**
     * The same submission as the secretariat sends it when it fills the form in for somebody else.
     */
    public static function filledInOnBehalfOf(User $traveller, array $overrides = []): array
    {
        return self::filledInFor($traveller, ['target_user' => $traveller->id] + $overrides);
    }
}
