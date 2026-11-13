<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * #203: the border is crossed after leaving and before returning, outbound before inbound.
 */
class BorderCrossingTimesTest extends DatabaseTestCase
{
    private const EMPTY_FOREIGN_AMOUNTS = [
        'travelling_expense_foreign' => '', 'accommodation_expense_foreign' => '', 'insurance_expense_foreign' => '',
        'other_expense_foreign' => '', 'participation_expense_foreign' => '', 'advance_expense_foreign' => '',
    ];

    public static function crossingsOutOfOrder(): array
    {
        // trip: 10. 3. 08:00 – 12. 3. 18:00
        return [
            'out before leaving' => ['2026-03-10T07:00', '2026-03-12T15:00', 'datetime_border_crossing_start'],
            'back after returning' => ['2026-03-10T10:00', '2026-03-12T19:00', 'datetime_border_crossing_end'],
            'back before out' => ['2026-03-11T10:00', '2026-03-10T12:00', 'datetime_border_crossing_end'],
        ];
    }

    #[DataProvider('crossingsOutOfOrder')]
    public function test_crossings_out_of_order_are_refused(string $out, string $back, string $wrongField): void
    {
        $trip = $this->confirmedTripAbroad();

        $response = $this->fileReport($trip, $out, $back);

        $response->assertSessionHasErrors($wrongField);
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
    }

    public static function crossingsInOrder(): array
    {
        return [
            'inside the trip' => ['2026-03-10T10:00', '2026-03-12T15:00'],
            'at the very start and end' => ['2026-03-10T08:00', '2026-03-12T18:00'],
            'out and back at the same time' => ['2026-03-11T10:00', '2026-03-11T10:00'],
        ];
    }

    #[DataProvider('crossingsInOrder')]
    public function test_crossings_in_order_are_accepted(string $out, string $back): void
    {
        $trip = $this->confirmedTripAbroad();

        $this->fileReport($trip, $out, $back)->assertSessionHasNoErrors();

        $this->assertSame(TripState::COMPLETED, $trip->fresh()->state);
    }

    public function test_crossings_are_checked_against_the_dates_sent_with_them(): void
    {
        $trip = $this->confirmedTripAbroad();

        $response = $this->fileReport($trip, '2026-03-09T20:00', '2026-03-12T15:00', ['datetime_start' => '2026-03-09T18:00']);

        $response->assertSessionHasNoErrors();
    }

    private function confirmedTripAbroad(): BusinessTrip
    {
        return BusinessTrip::factory()->foreign()->confirmed()
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-12 18:00'))->create();
    }

    private function fileReport(BusinessTrip $trip, string $out, string $back, array $overrides = [])
    {
        return $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, $overrides + [
            'datetime_border_crossing_start' => $out,
            'datetime_border_crossing_end' => $back,
        ] + self::EMPTY_FOREIGN_AMOUNTS));
    }
}
