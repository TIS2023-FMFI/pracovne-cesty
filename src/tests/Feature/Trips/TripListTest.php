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

    /** Tests of other features list every year: factory trips may start next year (1.7.9 lists this year by default). */
    private const ALL_YEARS = ['year' => 'all'];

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

        $response = $this->actingAs($traveller)->get(route($routeName, self::ALL_YEARS));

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

        $response = $this->asSecretariat()->get(route($routeName, self::ALL_YEARS));

        $response->assertViewIs('dashboard');
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $this->listedIds($response));
    }

    public function test_the_secretariat_gets_the_users_sorted_by_last_name(): void
    {
        $zeman = User::factory()->employee()->create(['last_name' => 'Zeman']);
        $adamec = User::factory()->employee()->create(['last_name' => 'Adamec']);
        $mazur = User::factory()->employee()->create(['last_name' => 'Mazur']);

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS));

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

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['filter' => 'all']));

        $this->assertEqualsCanonicalizing($trips->pluck('id')->all(), $this->listedIds($response));
    }

    public function test_filter_unconfirmed_lists_only_new_trips(): void
    {
        $trips = $this->tripsInNewConfirmedAndCompletedState();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['filter' => 'unconfirmed']));

        $this->assertSame([$trips['new']->id], $this->listedIds($response));
    }

    public function test_filter_unaccounted_lists_only_completed_trips(): void
    {
        $trips = $this->tripsInNewConfirmedAndCompletedState();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['filter' => 'unaccounted']));

        $this->assertSame([$trips['completed']->id], $this->listedIds($response));
    }

    public function test_an_unknown_filter_value_lists_everything(): void
    {
        $trips = $this->tripsInNewConfirmedAndCompletedState();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['filter' => 'no-such-filter']));

        $this->assertEqualsCanonicalizing($trips->pluck('id')->all(), $this->listedIds($response));
    }

    public function test_filter_by_user_lists_only_that_users_trips(): void
    {
        $traveller = User::factory()->employee()->create();
        $own = BusinessTrip::factory()->for($traveller)->create();
        $foreign = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['user' => $traveller->id]));

        $this->assertSame([$own->id], $this->listedIds($response));
        $this->assertNotNull(BusinessTrip::find($foreign->id));
    }

    public function test_the_filter_and_the_person_narrow_the_list_together(): void
    {
        $traveller = User::factory()->employee()->create();
        $wanted = BusinessTrip::factory()->for($traveller)->create();
        BusinessTrip::factory()->for($traveller)->completed()->create();
        BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['filter' => 'unconfirmed', 'user' => $traveller->id]));

        $this->assertSame([$wanted->id], $this->listedIds($response));
    }

    public static function userParametersThatMatchNobody(): array
    {
        return ['not a number' => ['abc'], 'unknown id' => ['999999']];
    }

    #[DataProvider('userParametersThatMatchNobody')]
    public function test_a_user_parameter_that_matches_nobody_lists_all_trips(string $user): void
    {
        $first = BusinessTrip::factory()->create();
        $second = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['user' => $user]));

        $response->assertOk();
        $listed = $response->viewData('trips')->pluck('id');
        $this->assertTrue($listed->contains($first->id) && $listed->contains($second->id));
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

        $response = $this->actingAs($traveller)->get(route('trip.index', self::ALL_YEARS + $query));

        $this->assertSame([$own->id], $this->listedIds($response));
    }

    // Year (1.7.9, O29) ---------------------------------------------------------------------------

    /**
     * The current trips (QA 13. 12.): a trip planned for next year is listed as soon as it is added, and a trip
     * from last year stays listed until it is closed or cancelled; finished trips of past years are not.
     */
    public function test_by_default_the_current_trips_are_listed(): void
    {
        $thisYear = $this->tripStartingIn(now()->year, null, 'closed');
        $nextYear = $this->tripStartingIn(now()->year + 1);
        $lastYearStillOpen = $this->tripStartingIn(now()->year - 1, null, 'completed');
        $this->tripStartingIn(now()->year - 1, null, 'closed');
        $this->tripStartingIn(now()->year - 1, null, 'cancelled');

        $response = $this->asSecretariat()->get(route('homepage', ['year' => null]));

        $this->assertEqualsCanonicalizing([$thisYear->id, $nextYear->id, $lastYearStillOpen->id], $this->listedIds($response));
        $response->assertSee('<option value="current" selected>Aktuálne cesty</option>', false);
    }

    public function test_a_traveller_sees_a_trip_planned_for_next_year_right_after_adding_it(): void
    {
        $traveller = User::factory()->employee()->create();
        $nextYear = $this->tripStartingIn(now()->year + 1, $traveller);

        $this->assertSame([$nextYear->id], $this->listedIds($this->actingAs($traveller)->get(route('homepage'))));
    }

    public function test_a_chosen_year_lists_only_the_trips_starting_in_it(): void
    {
        $thisYear = $this->tripStartingIn(now()->year);
        $this->tripStartingIn(now()->year + 1);
        $this->tripStartingIn(now()->year - 1, null, 'completed');

        $this->assertSame([$thisYear->id], $this->listedIds($this->asSecretariat()->get(route('trip.index', ['year' => now()->year]))));
    }

    public function test_another_year_can_be_chosen(): void
    {
        $this->tripStartingIn(now()->year);
        $lastYear = $this->tripStartingIn(now()->year - 1);

        $response = $this->asSecretariat()->get(route('trip.index', ['year' => now()->year - 1]));

        $this->assertSame([$lastYear->id], $this->listedIds($response));
        $this->assertSame(now()->year - 1, $response->viewData('period')->year());
    }

    public function test_all_years_can_be_listed_together(): void
    {
        $this->tripStartingIn(now()->year);
        $this->tripStartingIn(now()->year - 3);

        $this->assertCount(2, $this->listedIds($this->asSecretariat()->get(route('trip.index', ['year' => 'all']))));
    }

    public function test_an_unusable_year_falls_back_to_the_current_trips(): void
    {
        $nextYear = $this->tripStartingIn(now()->year + 1);
        $this->tripStartingIn(now()->year - 1, null, 'closed');

        $this->assertSame([$nextYear->id], $this->listedIds($this->asSecretariat()->get(route('trip.index', ['year' => 'abc']))));
    }

    public function test_the_travellers_own_list_hides_their_finished_trips_of_past_years_too(): void
    {
        $traveller = User::factory()->employee()->create();
        $thisYear = $this->tripStartingIn(now()->year, $traveller);
        $this->tripStartingIn(now()->year - 1, $traveller, 'closed');

        $this->assertSame([$thisYear->id], $this->listedIds($this->actingAs($traveller)->get(route('homepage'))));
    }

    public function test_the_year_switch_offers_the_years_with_trips_and_this_year_newest_first(): void
    {
        $this->tripStartingIn(now()->year - 2);
        $this->tripStartingIn(now()->year + 1);

        $response = $this->asSecretariat()->get(route('homepage'));

        $this->assertSame([now()->year + 1, now()->year, now()->year - 2], $response->viewData('years'));
        $response->assertSee('name="year"', false);
    }

    public static function workQueues(): array
    {
        return ['unconfirmed' => ['unconfirmed', 'create'], 'unaccounted' => ['unaccounted', 'completed']];
    }

    #[DataProvider('workQueues')]
    public function test_the_work_queues_list_every_year_unless_a_year_is_chosen(string $filter, string $state): void
    {
        $lastYear = $this->tripStartingIn(now()->year - 1, null, $state);
        $thisYear = $this->tripStartingIn(now()->year, null, $state);

        $queue = $this->asSecretariat()->get(route('homepage', ['filter' => $filter]));
        $chosen = $this->get(route('homepage', ['filter' => $filter, 'year' => now()->year]));

        $this->assertEqualsCanonicalizing([$lastYear->id, $thisYear->id], $this->listedIds($queue));
        $this->assertNull($queue->viewData('period')->year());
        $this->assertSame([$thisYear->id], $this->listedIds($chosen));
    }

    public function test_a_chosen_year_without_trips_is_still_offered_and_selected(): void
    {
        $response = $this->asSecretariat()->get(route('trip.index', ['year' => 1999]));

        $this->assertContains(1999, $response->viewData('years'));
        $response->assertSee('<option value="1999" selected>', false);
    }

    public function test_the_filter_the_person_and_the_year_are_chosen_in_one_form(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->asSecretariat()->get(route('homepage', ['year' => 2025, 'filter' => 'unconfirmed', 'user' => $traveller->id]))
            ->assertSee('<option value="unconfirmed" selected>', false)
            ->assertSee('<option value="'.$traveller->id.'" selected>', false)
            ->assertSee('<option value="2025" selected>', false);
    }

    // Sorting ------------------------------------------------------------------------------------

    public function test_trips_are_sorted_by_creation_date_newest_first_by_default(): void
    {
        $oldest = $this->tripCreatedAt('2026-01-01 10:00:00');
        $newest = $this->tripCreatedAt('2026-03-01 10:00:00');
        $middle = $this->tripCreatedAt('2026-02-01 10:00:00');

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS));

        $this->assertSame([$newest->id, $middle->id, $oldest->id], $this->listedIds($response));
    }

    public function test_sort_date_created_is_the_same_as_the_default(): void
    {
        $oldest = $this->tripCreatedAt('2026-01-01 10:00:00');
        $newest = $this->tripCreatedAt('2026-03-01 10:00:00');

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['sort' => 'date_created']));

        $this->assertSame([$newest->id, $oldest->id], $this->listedIds($response));
    }

    public function test_sort_date_start_orders_by_departure_earliest_first(): void
    {
        $late = BusinessTrip::factory()->between(Carbon::parse('2026-12-20 08:00'), Carbon::parse('2026-12-22 18:00'))->create();
        $early = BusinessTrip::factory()->between(Carbon::parse('2026-12-01 08:00'), Carbon::parse('2026-12-03 18:00'))->create();
        $middle = BusinessTrip::factory()->between(Carbon::parse('2026-12-10 08:00'), Carbon::parse('2026-12-12 18:00'))->create();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['sort' => 'date_start']));

        $this->assertSame([$early->id, $middle->id, $late->id], $this->listedIds($response));
    }

    public function test_sort_place_orders_alphabetically(): void
    {
        $zilina = BusinessTrip::factory()->create(['place' => 'Zilina']);
        $bratislava = BusinessTrip::factory()->create(['place' => 'Bratislava']);
        $kosice = BusinessTrip::factory()->create(['place' => 'Kosice']);

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['sort' => 'place']));

        $this->assertSame([$bratislava->id, $kosice->id, $zilina->id], $this->listedIds($response));
    }

    public function test_sort_sofia_id_orders_numerically_descending(): void
    {
        $nine = BusinessTrip::factory()->confirmed()->create(['sofia_id' => '9']);
        $hundred = BusinessTrip::factory()->confirmed()->create(['sofia_id' => '100']);
        $ten = BusinessTrip::factory()->confirmed()->create(['sofia_id' => '10']);

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['sort' => 'sofia_id']));

        $this->assertSame([$hundred->id, $ten->id, $nine->id], $this->listedIds($response));
    }

    public function test_an_unknown_sort_value_gives_the_default_order_newest_created_first(): void
    {
        $oldest = $this->tripCreatedAt('2026-01-01 10:00:00');
        $newest = $this->tripCreatedAt('2026-03-01 10:00:00');
        $middle = $this->tripCreatedAt('2026-02-01 10:00:00');

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['sort' => 'no-such-sort']));

        $response->assertOk();
        $this->assertSame([$newest->id, $middle->id, $oldest->id], $this->listedIds($response));
    }

    // The filters keep working when the sort value is unknown.
    public function test_a_bad_sort_value_does_not_disable_the_filters(): void
    {
        $new = BusinessTrip::factory()->create();
        BusinessTrip::factory()->confirmed()->create();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['filter' => 'unconfirmed', 'sort' => 'no-such-sort']));

        $this->assertSame([$new->id], $this->listedIds($response));
    }

    public function test_a_traveller_can_sort_own_trips(): void
    {
        $traveller = User::factory()->employee()->create();
        $zilina = BusinessTrip::factory()->for($traveller)->create(['place' => 'Zilina']);
        $bratislava = BusinessTrip::factory()->for($traveller)->create(['place' => 'Bratislava']);

        $response = $this->actingAs($traveller)->get(route('trip.index', self::ALL_YEARS + ['sort' => 'place']));

        $this->assertSame([$bratislava->id, $zilina->id], $this->listedIds($response));
    }

    // Pagination ---------------------------------------------------------------------------------

    public function test_the_first_page_holds_ten_of_eleven_trips_and_the_second_the_rest(): void
    {
        BusinessTrip::factory()->count(self::PAGE_SIZE + 1)->create();

        $firstPage = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS));
        $secondPage = $this->get(route('trip.index', self::ALL_YEARS + ['page' => 2]));

        $this->assertCount(self::PAGE_SIZE, $firstPage->viewData('trips')->items());
        $this->assertSame(self::PAGE_SIZE + 1, $firstPage->viewData('trips')->total());
        $this->assertCount(1, $secondPage->viewData('trips')->items());
    }

    public function test_the_paginator_links_keep_the_filter_and_sort_of_the_query_string(): void
    {
        BusinessTrip::factory()->count(self::PAGE_SIZE + 1)->create();

        $response = $this->asSecretariat()->get(route('trip.index', self::ALL_YEARS + ['filter' => 'unconfirmed', 'sort' => 'place']));

        $nextPageUrl = $response->viewData('trips')->nextPageUrl();
        $this->assertNotNull($nextPageUrl);
        parse_str(parse_url($nextPageUrl, PHP_URL_QUERY), $query);
        $this->assertSame(['year' => 'all', 'filter' => 'unconfirmed', 'sort' => 'place', 'page' => '2'], $query);
    }

    // --------------------------------------------------------------------------------------------

    private function asSecretariat(): static
    {
        return $this->actingAs(User::factory()->secretariat()->create());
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

    private function tripStartingIn(int $year, ?User $traveller = null, string $state = 'create'): BusinessTrip
    {
        $start = Carbon::create($year, 6, 10, 8);
        $factory = $state === 'create' ? BusinessTrip::factory() : BusinessTrip::factory()->{$state}();

        return ($traveller ? $factory->for($traveller) : $factory)
            ->create(['datetime_start' => $start, 'datetime_end' => $start->copy()->addDays(2)]);
    }

    private function tripCreatedAt(string $moment): BusinessTrip
    {
        return BusinessTrip::factory()->create(['created_at' => $moment]);
    }
}
