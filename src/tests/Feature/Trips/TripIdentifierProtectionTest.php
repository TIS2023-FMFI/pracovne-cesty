<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * The identifier, the state and the owner of a trip are decided by the application and the
 * secretariat; nothing a traveller posts may set them.
 */
class TripIdentifierProtectionTest extends DatabaseTestCase
{
    private const IDENTIFIER_BEFORE_CONFIRMATION = '0000';

    private const POSTED_IDENTIFIER = 'FAKE-123';

    public function test_traveller_cannot_give_a_new_trip_an_identifier(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(
            route('trip.store'),
            TripForm::filledInFor($traveller, ['sofia_id' => self::POSTED_IDENTIFIER])
        );

        $this->assertSame(self::IDENTIFIER_BEFORE_CONFIRMATION, BusinessTrip::sole()->sofia_id);
    }

    public function test_traveller_cannot_set_the_identifier_while_editing_an_unconfirmed_trip(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, [
                'country_id' => $trip->country_id,
                'place' => 'Changed place',
                'sofia_id' => self::POSTED_IDENTIFIER,
            ])
        );

        $trip->refresh();
        $this->assertSame('Changed place', $trip->place);
        $this->assertSame(self::IDENTIFIER_BEFORE_CONFIRMATION, $trip->sofia_id);
    }

    public function test_traveller_cannot_change_the_identifier_while_filing_the_report(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $assignedIdentifier = $trip->sofia_id;

        $this->actingAs($trip->user)->put(
            route('trip.update', $trip),
            TripForm::reportFor($trip, ['sofia_id' => self::POSTED_IDENTIFIER])
        );

        $trip->refresh();
        $this->assertSame(TripState::COMPLETED, $trip->state);
        $this->assertSame($assignedIdentifier, $trip->sofia_id);
    }

    public function test_secretariat_changes_the_identifier(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($secretariat)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, ['country_id' => $trip->country_id, 'sofia_id' => '2026-0042'])
        );

        $this->assertSame('2026-0042', $trip->fresh()->sofia_id);
    }

    public function test_identifier_stays_when_the_secretariat_edits_a_trip_without_posting_one(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $trip = BusinessTrip::factory()->confirmed()->create();
        $assignedIdentifier = $trip->sofia_id;

        $this->actingAs($secretariat)->put(
            route('trip.update', $trip),
            TripForm::reportFor($trip) + TripForm::filledInFor($trip->user, ['country_id' => $trip->country_id, 'place' => 'Changed place'])
        );

        $trip->refresh();
        $this->assertSame('Changed place', $trip->place);
        $this->assertSame($assignedIdentifier, $trip->sofia_id);
    }

    public function test_secretariat_cannot_reuse_the_identifier_of_another_trip(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $otherTrip = BusinessTrip::factory()->confirmed()->create();
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($secretariat)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, ['country_id' => $trip->country_id, 'sofia_id' => $otherTrip->sofia_id])
        );

        $response->assertSessionHasErrors('sofia_id');
        $this->assertSame(self::IDENTIFIER_BEFORE_CONFIRMATION, $trip->fresh()->sofia_id);
    }

    public function test_secretariat_gets_an_error_for_an_identifier_that_is_too_long(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($secretariat)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, ['country_id' => $trip->country_id, 'sofia_id' => str_repeat('9', 41)])
        );

        $response->assertSessionHasErrors('sofia_id');
    }

    public function test_posted_state_and_owner_are_ignored_when_a_trip_is_created(): void
    {
        $traveller = User::factory()->employee()->create();
        $colleague = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(
            route('trip.store'),
            TripForm::filledInFor($traveller, ['state' => TripState::CONFIRMED->value, 'user_id' => $colleague->id])
        );

        $trip = BusinessTrip::sole();
        $this->assertSame(TripState::NEW, $trip->state);
        $this->assertTrue($trip->user->is($traveller));
    }

    public function test_posted_state_and_owner_are_ignored_when_a_trip_is_edited(): void
    {
        $trip = BusinessTrip::factory()->create();
        $colleague = User::factory()->employee()->create();

        $this->actingAs($trip->user)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, [
                'country_id' => $trip->country_id,
                'state' => TripState::CLOSED->value,
                'user_id' => $colleague->id,
            ])
        );

        $trip->refresh();
        $this->assertSame(TripState::NEW, $trip->state);
        $this->assertFalse($trip->user->is($colleague));
    }
}
