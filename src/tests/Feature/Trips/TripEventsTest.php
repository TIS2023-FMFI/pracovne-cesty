<?php

namespace Tests\Feature\Trips;

use App\Events\CancellationRequested;
use App\Events\NoteAdded;
use App\Events\TripCancelled;
use App\Events\TripClosed;
use App\Events\TripConfirmed;
use App\Events\TripCreated;
use App\Events\TripUpdated;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Every change of a trip is announced once by its domain event (2A); the listeners send the mails.
 */
class TripEventsTest extends DatabaseTestCase
{
    private const EVENTS = [
        TripCreated::class, TripUpdated::class, TripConfirmed::class, TripCancelled::class,
        CancellationRequested::class, TripClosed::class, NoteAdded::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake(self::EVENTS);
    }

    public function test_a_new_trip_is_announced(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $this->assertOnlyAnnounced(TripCreated::class);
    }

    public function test_a_report_is_announced_as_an_update(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));

        $this->assertOnlyAnnounced(TripUpdated::class);
    }

    public function test_a_confirmation_of_a_traveller_outside_pritomnost_is_announced_without_absences(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->asSecretariat()->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        $this->assertOnlyAnnounced(TripConfirmed::class);
        Event::assertDispatched(TripConfirmed::class, fn (TripConfirmed $event) => ! $event->absencesRecorded);
    }

    public function test_the_state_changes_are_announced(): void
    {
        $this->asSecretariat()->put(route('trip.cancel', BusinessTrip::factory()->confirmed()->create()));
        $this->asSecretariat()->put(route('trip.close', BusinessTrip::factory()->completed()->create()));
        $trip = BusinessTrip::factory()->confirmed()->create();
        $this->actingAs($trip->user)->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'Zrušené.']);
        $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => 'Poznámka.']);

        foreach ([TripCancelled::class, TripClosed::class, CancellationRequested::class, NoteAdded::class] as $event) {
            Event::assertDispatchedTimes($event, 1);
        }
    }

    public function test_a_refused_change_is_not_announced(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->asSecretariat()->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042'])->assertSessionHasErrors('state');

        Event::assertNothingDispatched();
    }

    private function assertOnlyAnnounced(string $announced): void
    {
        Event::assertDispatchedTimes($announced, 1);
        foreach (array_diff(self::EVENTS, [$announced]) as $event) {
            Event::assertNotDispatched($event);
        }
    }

    private function asSecretariat(): static
    {
        return $this->actingAs(User::factory()->secretariat()->create());
    }
}
