<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * A form tells all its mistakes at once, so that nobody has to send it again and again to learn the next one (2A).
 */
class TripFormErrorsAtOnceTest extends DatabaseTestCase
{
    private const TAKEN_IDENTIFIER = '2026-0042';

    private const UNKNOWN_ATTENDANCE_NUMBER = '99999999';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_a_new_trip_shows_the_mistakes_in_the_traveller_the_trip_and_its_purpose_together(): void
    {
        $traveller = User::factory()->employee()->create(['department' => '']);
        $form = TripForm::filledInFor($traveller, ['department' => '', 'place' => '', 'event_url' => '']);

        $response = $this->actingAs($traveller)->post(route('trip.store'), $form);

        $response->assertSessionHasErrors(['department', 'place', 'event_url']);
    }

    public function test_a_new_trip_that_repeats_an_existing_one_is_told_so_with_the_other_mistakes(): void
    {
        $traveller = User::factory()->employee()->create(['department' => '']);
        $form = TripForm::filledInFor($traveller);
        BusinessTrip::factory()->for($traveller)->create(array_intersect_key($form, array_flip(['place', 'datetime_start', 'datetime_end'])));

        $response = $this->actingAs($traveller)->post(route('trip.store'), ['department' => ''] + $form);

        $response->assertSessionHasErrors(['department', 'duplicate']);
        $this->assertSame(1, BusinessTrip::count());
    }

    public function test_a_confirmation_shows_a_wrong_attendance_number_and_a_taken_identifier_together(): void
    {
        BusinessTrip::factory()->confirmed()->create(['sofia_id' => self::TAKEN_IDENTIFIER]);
        $trip = BusinessTrip::factory()->for(User::factory()->extern())->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.confirm', $trip), [
            'sofia_id' => self::TAKEN_IDENTIFIER,
            'dochadzka_id' => self::UNKNOWN_ATTENDANCE_NUMBER,
        ]);

        $response->assertSessionHasErrors(['sofia_id', 'dochadzka_id']);
    }

    public function test_a_report_shows_a_wrong_amount_and_a_missing_conclusion_together(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, [
            'travelling_expense_eur' => 'veľa',
            'accommodation_expense_eur' => 'ešte viac',
            'conclusion' => '',
        ]));

        $response->assertSessionHasErrors(['travelling_expense_eur', 'accommodation_expense_eur', 'conclusion']);
    }

    public function test_a_correction_by_the_secretariat_shows_a_wrong_field_and_a_taken_identifier_together(): void
    {
        BusinessTrip::factory()->confirmed()->create(['sofia_id' => self::TAKEN_IDENTIFIER]);
        $trip = BusinessTrip::factory()->confirmed()->create(['sofia_id' => '2026-0001']);

        $response = $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.update', $trip),
            TripForm::filledInFor($trip->user, [
                'country_id' => $trip->country_id,
                'place' => '',
                'sofia_id' => self::TAKEN_IDENTIFIER,
                'conclusion' => 'Správa.',
                'expense_estimation' => '',
            ]));

        $response->assertSessionHasErrors(['place', 'sofia_id']);
    }
}
