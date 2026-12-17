<?php

namespace Tests\Feature\Access;

use App\Models\BusinessTrip;
use App\Models\User;
use App\Support\TripListPeriod;
use App\ViewModels\MainMenu;
use App\ViewModels\WorkSummary;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Tests\DatabaseTestCase;

/** The menu, the work waiting on the home page, the own trips and the person a new trip is for (2B.9). */
class MenuAndWorkSummaryTest extends DatabaseTestCase
{
    public function test_the_menu_grows_with_the_permissions(): void
    {
        $factory = User::factory();

        $this->assertSame(['Moje cesty', 'Nová cesta', 'Návod'], array_keys(MainMenu::for($factory->employee()->create())));
        $this->assertSame(
            ['Všetky cesty', 'Moje cesty', 'Nová cesta', 'Návod'],
            array_keys(MainMenu::for($factory->management()->create()))
        );
        $menu = MainMenu::for($factory->secretariat()->create());
        $this->assertSame(['Všetky cesty', 'Ľudia', 'Moje cesty', 'Nová cesta', 'Nastavenia', 'Návod'], array_keys($menu));
        $this->assertSame(['ŠPP prvky', 'Zoznamy a lehoty', 'Nastavenia dokumentov'], array_keys($menu[MainMenu::SETTINGS]));
    }

    public function test_the_name_of_the_traveller_leads_to_all_their_trips_for_who_sees_everybody(): void
    {
        $trip = BusinessTrip::factory()->create();
        $theirTrips = e(route('homepage', ['user' => $trip->user_id, 'year' => TripListPeriod::ALL]));

        foreach ([User::factory()->secretariat()->create(), User::factory()->management()->create()] as $viewer) {
            $this->actingAs($viewer)->get(route('homepage', ['filter' => 'all', 'year' => TripListPeriod::ALL]))
                ->assertSee('href="'.$theirTrips.'"', false)
                ->assertSee(route('trip.edit', $trip), false);
        }
    }

    public function test_the_home_page_repeats_nothing_from_the_menu_but_adds_a_trip_for_the_chosen_person(): void
    {
        $person = User::factory()->employee()->create();
        $this->actingAs(User::factory()->secretariat()->create());

        $html = $this->get(route('homepage'))->assertDontSee('Pridať cestu')->getContent();
        $this->assertSame(1, substr_count($html, route('spp.manage')));
        $this->assertSame(1, substr_count($html, route('instructions')));

        $this->get(route('homepage', ['user' => $person->id]))
            ->assertSee(route('trip.create', ['user' => $person->id]), false)
            ->assertSee('ako '.$person->fullName());
    }

    public function test_the_summary_counts_the_trips_its_lists_show(): void
    {
        BusinessTrip::factory()->count(3)->create();
        BusinessTrip::factory()->count(2)->cancellationRequested()->create();
        BusinessTrip::factory()->completed()->create();
        BusinessTrip::factory()->confirmed()->create();
        $secretariat = User::factory()->secretariat()->create();

        $work = WorkSummary::for($secretariat);

        $this->assertSame([3, 2, 1], array_column($work, 'count'));
        foreach ($work as $queue) {
            $listed = $this->actingAs($secretariat)->get($queue['url'])->assertSee($queue['label'])->viewData('trips');
            $this->assertSame($queue['count'], $listed->total(), $queue['label']);
        }
    }

    public function test_only_who_processes_trips_has_a_work_summary(): void
    {
        $this->assertSame([], WorkSummary::for(User::factory()->employee()->create()));
        $this->assertSame([], WorkSummary::for(User::factory()->management()->create()));
    }

    public function test_the_secretariat_lists_only_their_own_trips(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $own = BusinessTrip::factory()->for($secretariat)->create();
        BusinessTrip::factory()->create();

        $listed = $this->actingAs($secretariat)->get(MainMenu::for($secretariat)['Moje cesty'])->viewData('trips');

        $this->assertSame([$own->id], $listed->pluck('id')->all());
    }

    public function test_the_secretariat_chooses_whom_the_new_trip_is_for(): void
    {
        $traveller = User::factory()->employee()->create();
        $left = User::factory()->employee()->inactive()->create();
        $this->actingAs(User::factory()->secretariat()->create());

        $this->get(route('trip.create'))
            ->assertSee('Pre koho')
            ->assertSee('<option value="'.Auth::id().'" selected>pre mňa</option>', false)
            ->assertSee('<option value="'.$traveller->id.'" >', false)
            ->assertViewHas('travellers', static fn (Collection $travellers) => $travellers->doesntContain(
                static fn (string $name, int $id) => $id === $left->id
            ));

        $this->get(route('trip.create', ['user' => $traveller->id]))
            ->assertSee('<option value="'.$traveller->id.'" selected>', false);
    }

    public function test_nobody_else_is_asked_or_may_choose(): void
    {
        $colleague = User::factory()->employee()->create();

        foreach (['employee', 'management'] as $account) {
            $user = User::factory()->{$account}()->create();
            $page = $this->actingAs($user)->get(route('trip.create', ['user' => $colleague->id]));

            $page->assertDontSee('Pre koho');
            $this->assertTrue($page->viewData('user')->is($user));
        }
    }

    public function test_a_garbled_person_in_the_address_is_no_crash(): void
    {
        $this->actingAs(User::factory()->secretariat()->create());

        $this->get(route('homepage', ['user' => ['x', 'y']]))->assertOk();
        $this->get(route('trip.create', ['user' => ['x', 'y']]))
            ->assertRedirect(route('homepage'))
            ->assertSessionHasErrors();
    }

    public function test_the_secretariat_confirms_their_own_trip(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $trip = BusinessTrip::factory()->for($secretariat)->create();

        $this->actingAs($secretariat)->put(route('trip.confirm', $trip), ['sofia_id' => '2026/0042'])->assertSessionHasNoErrors();

        $this->assertSame('2026/0042', $trip->fresh()->sofia_id);
    }
}
