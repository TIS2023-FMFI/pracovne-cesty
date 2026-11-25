<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * #208: a new trip starts at 08:00 and ends at 18:00 unless the traveller changes the time.
 */
class DefaultTripTimesTest extends DatabaseTestCase
{
    public function test_the_new_trip_form_offers_eight_to_six(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->get(route('trip.create'));

        $response->assertOk();
        $response->assertSee('name="datetime_start_time" value="08:00"', false);
        $response->assertSee('name="datetime_end_time" value="18:00"', false);
        // date and time are combined into the field the server reads
        $response->assertSee('type="hidden" name="datetime_start"', false);
        $response->assertSee('type="hidden" name="datetime_end"', false);
    }

    public function test_after_a_failed_submission_the_entered_date_and_time_come_back(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)
            ->withSession(['_old_input' => ['datetime_start' => '2026-12-10T06:30']])
            ->get(route('trip.create'));

        $response->assertSee('name="datetime_start_date" value="2026-12-10"', false);
        $response->assertSee('name="datetime_start_time" value="06:30"', false);
    }

    public function test_without_javascript_the_date_and_time_fields_are_combined_by_the_server(): void
    {
        $traveller = User::factory()->employee()->create();
        $form = TripForm::filledInFor($traveller, [
            'datetime_start' => '', 'datetime_start_date' => '2026-12-10', 'datetime_start_time' => '08:00',
            'datetime_end' => '', 'datetime_end_date' => '2026-12-12', 'datetime_end_time' => '18:00',
        ]);

        $this->actingAs($traveller)->post(route('trip.store'), $form)->assertSessionHasNoErrors();

        $trip = BusinessTrip::sole();
        $this->assertSame('2026-12-10 08:00', $trip->datetime_start->format('Y-m-d H:i'));
        $this->assertSame('2026-12-12 18:00', $trip->datetime_end->format('Y-m-d H:i'));
    }

    public function test_both_inputs_have_an_accessible_name(): void
    {
        $response = $this->actingAs(User::factory()->employee()->create())->get(route('trip.create'));

        $response->assertSee('aria-label="Začiatok cesty – dátum"', false);
        $response->assertSee('aria-label="Začiatok cesty – čas"', false);
    }

    public function test_the_new_trip_form_suggests_the_end_date_from_the_start(): void
    {
        $this->actingAs(User::factory()->employee()->create())->get(route('trip.create'))
            ->assertSee('js/trip-dates.js', false)
            ->assertSee('data-end-date-hint', false);
    }
}
