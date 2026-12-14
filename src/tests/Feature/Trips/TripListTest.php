<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * The list of trips on the home page: what each kind of user sees, and how it is filtered,
 * sorted and paginated. Asserts on the data handed to the view, not on HTML.
 */
class TripListTest extends DatabaseTestCase
{
    private const PAGE_SIZE = 10;

    /** @return array<string, array{string}> */
    public static function listEntryPoints(): array
    {
        return ['homepage' => ['homepage'], 'trip index' => ['trip.index']];
    }

    // Who sees what ------------------------------------------------------------------------------

    #[DataProvider('listEntryPoints')]
    public function test_a_traveller_sees_only_own_trips_and_gets_no_user_list(string $routeName): void
    {
        $traveller = User::factory()->employee()->create();
        $own = BusinessTrip::factory()->for($traveller)->create();
        $foreign = BusinessTrip::factory()->create();

        $response = $this->actingAs($traveller)->get(route($routeName));

        $response->assertOk();
        $response->assertViewIs('dashboard');
        $this->assertSame([$own->id], $this->listedIds($response));
        $this->assertNotContains($foreign->id, $this->listedIds($response));
        $this->assertNull($response->viewData('users'));
    }

    #[DataProvider('listEntryPoints')]
    public function test_the_secretariat_sees_everybodys_trips(string $routeName): void
    {
        $first = BusinessTrip::factory()->create();
        $second = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->get(route($routeName));

        $response->assertViewIs('dashboard');
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $this->listedIds($response));
    }

    public function test_the_secretariat_gets_the_users_sorted_by_last_name(): void
    {
        $zeman = User::factory()->employee()->create(['last_name' => 'Zeman']);
        $adamec = User::factory()->employee()->create(['last_name' => 'Adamec']);
        $mazur = User::factory()->employee()->create(['last_name' => 'Mazur']);

        $response = $this->asSecretariat()->get(route('trip.index'));

        $lastNames = $response->viewData('users')->pluck('last_name')->all();
        $this->assertContains('Adamec', $lastNames);
        $this->assertLessThan(array_search('Mazur', $lastNames), array_search('Adamec', $lastNames));
        $this->assertLessThan(array_search('Zeman', $lastNames), array_search('Mazur', $lastNames));
        $this->assertCount(User::count(), $response->viewData('users'));
        unset($zeman, $adamec, $mazur);
    }

    // Filters (secretariat) ----------------------------------------------------------------------

    public function test_filter_all_lists_trips_in_every_state(): void
    {
        $trips = $this->tripsInNewConfirmedAndCompletedState();

        $response = $this->asSecretariat()->get(route('trip.index', ['filter' => 'all']));

        $this->assertEqualsCanonicalizing($trips->pluck('id')->all(), $this->listedIds($response));
    }

    public function test_filter_unconfirmed_lists_only_new_trips(): void
    {
        $trips = $this->tripsInNewConfirmedAndCompletedState();

        $response = $this->asSecretariat()->get(route('trip.index', ['filter' => 'unconfirmed']));

        $this->assertSame([$trips['new']->id], $this->listedIds($response));
    }

    public function test_filter_unaccounted_lists_only_completed_trips(): void
    {
        $trips = $this->tripsInNewConfirmedAndCompletedState();

        $response = $this->asSecretariat()->get(route('trip.index', ['filter' => 'unaccounted']));

        $this->assertSame([$trips['completed']->id], $this->listedIds($response));
    }

    public function test_an_unknown_filter_value_lists_everything(): void
    {
        $trips = $this->tripsInNewConfirmedAndCompletedState();

        $response = $this->asSecretariat()->get(route('trip.index', ['filter' => 'no-such-filter']));

        $this->assertEqualsCanonicalizing($trips->pluck('id')->all(), $this->listedIds($response));
    }

    public function test_filter_by_user_lists_only_that_users_trips(): void
    {
        $traveller = User::factory()->employee()->create();
        $own = BusinessTrip::factory()->for($traveller)->create();
        $foreign = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->get(route('trip.index', ['user' => $traveller->id]));

        $this->assertSame([$own->id], $this->listedIds($response));
        $this->assertNotNull(BusinessTrip::find($foreign->id));
    }

    public function test_filter_takes_precedence_over_user(): void
    {
        $traveller = User::factory()->employee()->create();
        $ownCompleted = BusinessTrip::factory()->for($traveller)->completed()->create();
        $foreignNew = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->get(route('trip.index', ['filter' => 'unconfirmed', 'user' => $traveller->id]));

        $this->assertSame([$foreignNew->id], $this->listedIds($response));
        $this->assertNotNull(BusinessTrip::find($ownCompleted->id));
    }

    public static function userParametersThatMatchNobody(): array
    {
        return ['not a number' => ['abc'], 'unknown id' => ['999999']];
    }

    // Known defect (C14): the controller falls back to the unfiltered list, but dashboard.blade.php:80 then reads
    // ->status of the missing selected user and the page fails with HTTP 500.
    #[DataProvider('userParametersThatMatchNobody')]
    public function test_a_user_parameter_that_matches_nobody_breaks_the_page(string $user): void
    {
        BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->get(route('trip.index', ['user' => $user]));

        $response->assertStatus(500);
        $this->assertStringContainsString('"status" on null', $response->exception->getMessage());
    }

    // A traveller cannot widen the list ----------------------------------------------------------

    public static function wideningParameters(): array
    {
        return [
            'filter all' => [['filter' => 'all']],
            'filter unconfirmed' => [['filter' => 'unconfirmed']],
            'other user' => [['user' => 'OTHER']],
        ];
    }

    #[DataProvider('wideningParameters')]
    public function test_a_traveller_passing_filter_or_user_still_sees_only_own_trips(array $query): void
    {
        $traveller = User::factory()->employee()->create();
        $other = User::factory()->employee()->create();
        $own = BusinessTrip::factory()->for($traveller)->create();
        BusinessTrip::factory()->for($other)->create();
        $query = array_map(static fn ($value) => $value === 'OTHER' ? $other->id : $value, $query);

        $response = $this->actingAs($traveller)->get(route('trip.index', $query));

        $this->assertSame([$own->id], $this->listedIds($response));
    }

    // Sorting ------------------------------------------------------------------------------------

    public function test_trips_are_sorted_by_creation_date_newest_first_by_default(): void
    {
        $oldest = $this->tripCreatedAt('2026-01-01 10:00:00');
        $newest = $this->tripCreatedAt('2026-03-01 10:00:00');
        $middle = $this->tripCreatedAt('2026-02-01 10:00:00');

        $response = $this->asSecretariat()->get(route('trip.index'));

        $this->assertSame([$newest->id, $middle->id, $oldest->id], $this->listedIds($response));
    }

    public function test_sort_date_created_is_the_same_as_the_default(): void
    {
        $oldest = $this->tripCreatedAt('2026-01-01 10:00:00');
        $newest = $this->tripCreatedAt('2026-03-01 10:00:00');

        $response = $this->asSecretariat()->get(route('trip.index', ['sort' => 'date_created']));

        $this->assertSame([$newest->id, $oldest->id], $this->listedIds($response));
    }

    public function test_sort_date_start_orders_by_departure_earliest_first(): void
    {
        $late = BusinessTrip::factory()->between(Carbon::parse('2026-12-20 08:00'), Carbon::parse('2026-12-22 18:00'))->create();
        $early = BusinessTrip::factory()->between(Carbon::parse('2026-12-01 08:00'), Carbon::parse('2026-12-03 18:00'))->create();
        $middle = BusinessTrip::factory()->between(Carbon::parse('2026-12-10 08:00'), Carbon::parse('2026-12-12 18:00'))->create();

        $response = $this->asSecretariat()->get(route('trip.index', ['sort' => 'date_start']));

        $this->assertSame([$early->id, $middle->id, $late->id], $this->listedIds($response));
    }

    public function test_sort_place_orders_alphabetically(): void
    {
        $zilina = BusinessTrip::factory()->create(['place' => 'Zilina']);
        $bratislava = BusinessTrip::factory()->create(['place' => 'Bratislava']);
        $kosice = BusinessTrip::factory()->create(['place' => 'Kosice']);

        $response = $this->asSecretariat()->get(route('trip.index', ['sort' => 'place']));

        $this->assertSame([$bratislava->id, $kosice->id, $zilina->id], $this->listedIds($response));
    }

    public function test_sort_sofia_id_orders_numerically_descending(): void
    {
        $nine = BusinessTrip::factory()->confirmed()->create(['sofia_id' => '9']);
        $hundred = BusinessTrip::factory()->confirmed()->create(['sofia_id' => '100']);
        $ten = BusinessTrip::factory()->confirmed()->create(['sofia_id' => '10']);

        $response = $this->asSecretariat()->get(route('trip.index', ['sort' => 'sofia_id']));

        $this->assertSame([$hundred->id, $ten->id, $nine->id], $this->listedIds($response));
    }

    public function test_an_unknown_sort_value_still_lists_the_trips(): void
    {
        $first = $this->tripCreatedAt('2026-03-01 10:00:00');
        $second = $this->tripCreatedAt('2026-01-01 10:00:00');

        $response = $this->asSecretariat()->get(route('trip.index', ['sort' => 'no-such-sort']));

        $response->assertOk();
        // No ORDER BY is applied, so the order is whatever the database returns; only the content is pinned.
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $this->listedIds($response));
    }

    // Known defect (C15): the validator rules include 'sort' (in:sofia_id,place,date_created,date_start), but
    // the validated data holds only filter and user, so a bad sort value is never rejected and
    // the filter/user parameters are not affected by it. BusinessTripController.php:59-66.
    public function test_a_bad_sort_value_does_not_disable_the_filters(): void
    {
        $new = BusinessTrip::factory()->create();
        BusinessTrip::factory()->confirmed()->create();

        $response = $this->asSecretariat()->get(route('trip.index', ['filter' => 'unconfirmed', 'sort' => 'no-such-sort']));

        $this->assertSame([$new->id], $this->listedIds($response));
    }

    public function test_a_traveller_can_sort_own_trips(): void
    {
        $traveller = User::factory()->employee()->create();
        $zilina = BusinessTrip::factory()->for($traveller)->create(['place' => 'Zilina']);
        $bratislava = BusinessTrip::factory()->for($traveller)->create(['place' => 'Bratislava']);

        $response = $this->actingAs($traveller)->get(route('trip.index', ['sort' => 'place']));

        $this->assertSame([$bratislava->id, $zilina->id], $this->listedIds($response));
    }

    // Pagination ---------------------------------------------------------------------------------

    public function test_the_first_page_holds_ten_of_eleven_trips_and_the_second_the_rest(): void
    {
        BusinessTrip::factory()->count(self::PAGE_SIZE + 1)->create();

        $firstPage = $this->asSecretariat()->get(route('trip.index'));
        $secondPage = $this->get(route('trip.index', ['page' => 2]));

        $this->assertCount(self::PAGE_SIZE, $firstPage->viewData('trips')->items());
        $this->assertSame(self::PAGE_SIZE + 1, $firstPage->viewData('trips')->total());
        $this->assertCount(1, $secondPage->viewData('trips')->items());
    }

    public function test_the_paginator_links_keep_the_filter_and_sort_of_the_query_string(): void
    {
        BusinessTrip::factory()->count(self::PAGE_SIZE + 1)->create();

        $response = $this->asSecretariat()->get(route('trip.index', ['filter' => 'unconfirmed', 'sort' => 'place']));

        $nextPageUrl = $response->viewData('trips')->nextPageUrl();
        $this->assertNotNull($nextPageUrl);
        parse_str(parse_url($nextPageUrl, PHP_URL_QUERY), $query);
        $this->assertSame(['filter' => 'unconfirmed', 'sort' => 'place', 'page' => '2'], $query);
    }

    // --------------------------------------------------------------------------------------------

    private function asSecretariat(): static
    {
        return $this->actingAs(User::factory()->admin()->create());
    }

    /** @return list<int> trip ids in the order the view receives them */
    private function listedIds(TestResponse $response): array
    {
        return array_map(static fn (BusinessTrip $trip) => $trip->id, $response->viewData('trips')->items());
    }

    /** @return Collection<string, BusinessTrip> keyed new, confirmed, completed */
    private function tripsInNewConfirmedAndCompletedState()
    {
        return collect([
            'new' => BusinessTrip::factory()->create(),
            'confirmed' => BusinessTrip::factory()->confirmed()->create(),
            'completed' => BusinessTrip::factory()->completed()->create(),
        ]);
    }

    private function tripCreatedAt(string $moment): BusinessTrip
    {
        return BusinessTrip::factory()->create(['created_at' => $moment]);
    }
}
