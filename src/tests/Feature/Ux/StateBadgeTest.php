<?php

namespace Tests\Feature\Ux;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;

/**
 * The state of a trip is said in words, not only by an icon.
 */
class StateBadgeTest extends DatabaseTestCase
{
    public function test_the_list_names_the_state_of_each_trip(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        BusinessTrip::factory()->create();
        BusinessTrip::factory()->confirmed()->create();

        $html = $this->actingAs($secretariat)->get(route('homepage', ['filter' => 'all', 'year' => 'all']))->getContent();

        $this->assertMatchesRegularExpression('/>\s*'.TripState::NEW->inSlovak().'\s*</', $html);
        $this->assertMatchesRegularExpression('/>\s*'.TripState::CONFIRMED->inSlovak().'\s*</', $html);
    }

    public function test_the_badge_uses_the_colour_of_the_state_and_a_readable_text(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        BusinessTrip::factory()->create();

        $html = $this->actingAs($secretariat)->get(route('homepage', ['filter' => 'all', 'year' => 'all']))->getContent();

        $this->assertStringContainsString('background-color: '.TripState::NEW->iconColor(), $html);
        $this->assertStringContainsString('color: '.TripState::NEW->labelTextColor(), $html);
    }

    public function test_the_trip_page_shows_the_state_badge(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $html = $this->actingAs($trip->user)->get(route('trip.edit', $trip))->getContent();

        $this->assertMatchesRegularExpression('/class="badge state-badge"[^>]*>.*'.TripState::CONFIRMED->inSlovak().'\s*<\/span>/s', $html);
    }
}
