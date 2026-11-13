<?php

namespace Tests\Feature\Trips;

use App\Models\User;
use Tests\DatabaseTestCase;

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
}
