<?php

namespace Tests\Feature\Ux;

use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;

/**
 * The bar stays in view while scrolling and the trip page leads back to the list the user came from.
 */
class NavigationTest extends DatabaseTestCase
{
    public function test_the_top_bar_stays_visible_while_scrolling(): void
    {
        $secretariat = User::factory()->admin()->create();

        $html = $this->actingAs($secretariat)->get(route('homepage'))->getContent();

        $this->assertMatchesRegularExpression('/<div class="[^"]*\bsticky-top\b[^"]*"/', $html);
    }

    public function test_back_link_returns_to_the_remembered_filter_and_sort(): void
    {
        $secretariat = User::factory()->admin()->create();
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($secretariat)->get(route('homepage', ['filter' => 'unconfirmed', 'sort' => 'place']));
        $html = $this->get(route('trip.edit', $trip))->getContent();

        $this->assertStringContainsString(
            'href="'.e(route('homepage', ['filter' => 'unconfirmed', 'sort' => 'place'])).'"',
            $html
        );
        $this->assertStringContainsString('Späť na zoznam', $html);
    }

    public function test_back_link_is_the_plain_list_when_no_list_was_visited(): void
    {
        $secretariat = User::factory()->admin()->create();
        $trip = BusinessTrip::factory()->create();

        $html = $this->actingAs($secretariat)->get(route('trip.edit', $trip))->getContent();

        $this->assertStringContainsString('<a href="'.route('homepage').'" class="btn btn-sm btn-outline-secondary mb-2">Späť na zoznam', $html);
    }

    public function test_the_list_of_a_traveller_is_remembered_too(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->get(route('homepage', ['sort' => 'date_start']));
        $html = $this->get(route('trip.edit', $trip))->getContent();

        $this->assertStringContainsString('href="'.route('homepage', ['sort' => 'date_start']).'"', $html);
    }
}
