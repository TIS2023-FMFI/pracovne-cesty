<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use App\Support\SlovakDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Where a trip goes (decisions of 23. 11. 2026): a link to the event or an invitation is required (O20, #205),
 * the institution is required (1.7.7) and colleagues travelling along can be named (1.7.8).
 */
class TripDestinationTest extends DatabaseTestCase
{
    private const NEITHER_LINK_NOR_DOCUMENT = 'Vyplňte odkaz na udalosť alebo nahrajte dokument (napr. pozvánku).';

    private User $traveller;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('uploads');
        $this->traveller = User::factory()->employee()->create();
    }

    // Link or document (1.7.6) -----------------------------------------------------------------------

    public function test_a_new_trip_needs_a_link_or_a_document(): void
    {
        $this->store(['event_url' => ''])
            ->assertSessionHasErrors(['event_url' => self::NEITHER_LINK_NOR_DOCUMENT]);

        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_a_link_alone_is_enough(): void
    {
        $this->store(['event_url' => 'https://konferencia.example.org'])->assertSessionHasNoErrors();
    }

    public function test_a_document_alone_is_enough(): void
    {
        $this->store(['event_url' => '', 'upload_name' => UploadedFile::fake()->create('pozvanka.pdf', 20, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $this->assertNotNull(BusinessTrip::sole()->upload_name);
    }

    public function test_an_older_trip_without_link_and_document_can_still_be_edited(): void
    {
        $trip = BusinessTrip::factory()->create(['event_url' => null, 'upload_name' => null, 'institution' => null]);

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, ['event_url' => '', 'institution' => '']))
            ->assertSessionHasNoErrors();
    }

    public function test_the_link_of_a_trip_without_a_document_cannot_be_emptied(): void
    {
        $trip = BusinessTrip::factory()->create(['user_id' => $this->traveller->id, 'event_url' => 'https://a.sk', 'upload_name' => null]);

        $this->actingAs($this->traveller)
            ->put(route('trip.update', $trip), TripForm::filledInFor($this->traveller, ['event_url' => '']))
            ->assertSessionHasErrors(['event_url' => self::NEITHER_LINK_NOR_DOCUMENT]);
    }

    // Institution (1.7.7) ----------------------------------------------------------------------------

    public function test_a_new_trip_needs_the_institution(): void
    {
        $this->store(['institution' => ''])->assertSessionHasErrors('institution');
    }

    public function test_the_institution_is_stored_and_shown(): void
    {
        $this->store(['institution' => 'Technische Universität Wien'])->assertSessionHasNoErrors();
        $trip = BusinessTrip::sole();

        $this->assertSame('Technische Universität Wien', $trip->institution);
        $this->actingAs($this->traveller)->get(route('trip.edit', $trip))->assertSee('Technische Universität Wien');
        // The list shows one year (1.7.9); the trip may start next year (late in December)
        $this->actingAs($this->traveller)->get(route('homepage', ['year' => $trip->datetime_start->year]))
            ->assertSee('Technische Universität Wien');
    }

    public function test_a_filled_institution_cannot_be_emptied(): void
    {
        $trip = BusinessTrip::factory()->create(['user_id' => $this->traveller->id, 'institution' => 'UK']);

        $this->actingAs($this->traveller)
            ->put(route('trip.update', $trip), TripForm::filledInFor($this->traveller, ['institution' => '']))
            ->assertSessionHasErrors('institution');
    }

    // Companions (1.7.8) -----------------------------------------------------------------------------

    public function test_colleagues_travelling_along_are_remembered(): void
    {
        [$first, $second] = User::factory()->employee()->count(2)->create();

        $this->store(['companions' => [$first->id, $second->id], 'companions_listed' => '1'])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$first->id, $second->id], BusinessTrip::sole()->companions->modelKeys());
    }

    public function test_companions_are_optional(): void
    {
        $this->store(['companions_listed' => '1'])->assertSessionHasNoErrors();

        $this->assertCount(0, BusinessTrip::sole()->companions);
    }

    public function test_the_traveller_and_unknown_people_are_not_companions(): void
    {
        $this->store(['companions' => [$this->traveller->id], 'companions_listed' => '1'])->assertSessionHasErrors('companions.0');
        $this->store(['companions' => [999999], 'companions_listed' => '1'])->assertSessionHasErrors('companions.0');
    }

    public function test_companions_can_be_changed_while_the_trip_is_new(): void
    {
        [$first, $second] = User::factory()->employee()->count(2)->create();
        $trip = BusinessTrip::factory()->create(['user_id' => $this->traveller->id]);
        $trip->companions()->attach($first);

        $this->actingAs($this->traveller)
            ->put(route('trip.update', $trip), TripForm::filledInFor($this->traveller, ['companions' => [$second->id], 'companions_listed' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertSame([$second->id], $trip->fresh()->companions->modelKeys());
    }

    public function test_a_form_without_the_companion_list_leaves_them_alone(): void
    {
        $first = User::factory()->employee()->create();
        $trip = BusinessTrip::factory()->create(['user_id' => $this->traveller->id]);
        $trip->companions()->attach($first);

        $this->actingAs($this->traveller)
            ->put(route('trip.update', $trip), TripForm::filledInFor($this->traveller))
            ->assertSessionHasNoErrors();

        $this->assertSame([$first->id], $trip->fresh()->companions->modelKeys());
    }

    public function test_the_trip_page_names_companions_and_links_a_trip_the_viewer_may_open(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $colleague = User::factory()->employee()->create(['first_name' => 'Eva', 'last_name' => 'Kolegová']);
        $trip = BusinessTrip::factory()->create(['user_id' => $this->traveller->id]);
        $colleaguesTrip = BusinessTrip::factory()->between($trip->datetime_start, $trip->datetime_end)
            ->create(['user_id' => $colleague->id]);
        $trip->companions()->attach($colleague);

        $this->actingAs($secretariat)->get(route('trip.edit', $trip))
            ->assertSee('Eva Kolegová')
            ->assertSee(route('trip.edit', $colleaguesTrip), false);
        $this->actingAs($this->traveller)->get(route('trip.edit', $trip))
            ->assertSee('Eva Kolegová')
            ->assertDontSee(route('trip.edit', $colleaguesTrip), false);
    }

    public function test_a_cancelled_trip_of_a_companion_is_not_linked(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $colleague = User::factory()->employee()->create();
        $trip = BusinessTrip::factory()->create(['user_id' => $this->traveller->id]);
        $cancelled = BusinessTrip::factory()->cancelled()->between($trip->datetime_start->copy()->subDay(), $trip->datetime_end)
            ->create(['user_id' => $colleague->id]);
        $real = BusinessTrip::factory()->between($trip->datetime_start, $trip->datetime_end)->create(['user_id' => $colleague->id]);
        $trip->companions()->attach($colleague);

        $this->actingAs($secretariat)->get(route('trip.edit', $trip))
            ->assertSee(route('trip.edit', $real), false)
            ->assertDontSee(route('trip.edit', $cancelled), false);
    }

    // Report deadline in the list (O42) --------------------------------------------------------------

    public function test_the_list_shows_the_report_deadline_ten_days_after_the_trip(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create(['user_id' => $this->traveller->id]);

        $this->actingAs($this->traveller)->get(route('homepage', ['year' => 'all']))
            ->assertSee('Správu podať do: '.SlovakDate::date($trip->datetime_end->copy()->addDays(10)));
    }

    // --------------------------------------------------------------------------------------------------

    private function store(array $overrides)
    {
        return $this->actingAs($this->traveller)
            ->post(route('trip.store'), TripForm::filledInFor($this->traveller, $overrides));
    }
}
