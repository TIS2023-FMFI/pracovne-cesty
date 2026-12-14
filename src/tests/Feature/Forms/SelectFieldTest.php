<?php

namespace Tests\Feature\Forms;

use App\Models\BusinessTrip;
use App\Models\Country;
use App\Models\TripPurpose;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * The drop-down fields tell the traveller what is wrong and keep the chosen option after a failed submission.
 */
class SelectFieldTest extends DatabaseTestCase
{
    private const UNKNOWN_ID = 999999;

    private function submitFromCreateForm(User $traveller, array $overrides)
    {
        return $this->actingAs($traveller)->from(route('trip.create'))->followingRedirects()
            ->post(route('trip.store'), TripForm::filledInFor($traveller, $overrides));
    }

    public function test_an_invalid_transport_shows_its_error_next_to_the_field(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->submitFromCreateForm($traveller, ['transport_id' => self::UNKNOWN_ID])
            ->assertSee('class="invalid-feedback"', false)
            ->assertSee('označený dopravný prostriedok je neplatný.');
    }

    public function test_the_chosen_options_come_back_after_a_failure_caused_by_another_field(): void
    {
        $traveller = User::factory()->employee()->create();
        $country = Country::query()->orderByDesc('id')->first();
        $purpose = TripPurpose::query()->orderByDesc('id')->first();

        $this->submitFromCreateForm($traveller, ['place' => '', 'country_id' => $country->id, 'trip_purpose_id' => $purpose->id])
            ->assertSee('value="'.$country->id.'" selected', false)
            ->assertSee('value="'.$purpose->id.'" selected', false);
    }

    public function test_the_edit_form_prefers_the_submitted_option_over_the_stored_one(): void
    {
        $trip = BusinessTrip::factory()->create();
        $other = TripPurpose::query()->where('id', '!=', $trip->trip_purpose_id)->firstOrFail();

        $this->actingAs($trip->user)->withSession(['_old_input' => ['trip_purpose_id' => $other->id]])
            ->get(route('trip.edit', $trip))
            ->assertSee('value="'.$other->id.'" selected', false);
    }
}
