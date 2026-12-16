<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Exceptions\Handler;
use App\Models\BusinessTrip;
use App\Models\Country;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Which action moves a trip from which state to which, and for whom.
 *
 *   NEW --confirm--> CONFIRMED --report--> COMPLETED --close--> CLOSED
 *   NEW, CONFIRMED --request cancellation--> CANCELLATION_REQUEST
 *   NEW, CONFIRMED, CANCELLATION_REQUEST --cancel--> CANCELLED
 */
class TripLifecycleTest extends DatabaseTestCase
{
    private const NEW_IDENTIFIER = '2026-0042';

    /** @return array<string, array{TripState}> */
    private static function statesExcept(TripState ...$excluded): array
    {
        return collect(TripState::cases())
            ->reject(static fn (TripState $state) => in_array($state, $excluded, true))
            ->mapWithKeys(static fn (TripState $state) => [$state->name => [$state]])
            ->all();
    }

    public static function allStates(): array
    {
        return self::statesExcept();
    }

    // Confirmation -------------------------------------------------------------------------------

    public function test_secretariat_confirms_a_new_trip_and_assigns_its_identifier(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->put(route('trip.confirm', $trip), ['sofia_id' => self::NEW_IDENTIFIER]);

        $response->assertRedirect(route('trip.edit', $trip));
        $trip->refresh();
        $this->assertSame(TripState::CONFIRMED, $trip->state);
        $this->assertSame(self::NEW_IDENTIFIER, $trip->sofia_id);
    }

    public static function statesThatCannotBeConfirmed(): array
    {
        return self::statesExcept(TripState::NEW);
    }

    #[DataProvider('statesThatCannotBeConfirmed')]
    public function test_only_a_new_trip_can_be_confirmed(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();
        $identifierBefore = $trip->sofia_id;

        $response = $this->asSecretariat()->put(route('trip.confirm', $trip), ['sofia_id' => self::NEW_IDENTIFIER]);

        $response->assertSessionHasErrors('state');
        $this->assertTripStillInState($trip, $state);
        $this->assertSame($identifierBefore, $trip->fresh()->sofia_id);
    }

    public function test_confirmation_requires_an_identifier(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->put(route('trip.confirm', $trip), []);

        $response->assertSessionHasErrors('sofia_id');
        $this->assertTripStillInState($trip, TripState::NEW);
    }

    public function test_confirmation_refuses_an_identifier_another_trip_already_has(): void
    {
        $confirmed = BusinessTrip::factory()->confirmed()->create();
        $trip = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()->put(route('trip.confirm', $trip), ['sofia_id' => $confirmed->sofia_id]);

        $response->assertSessionHasErrors('sofia_id');
        $this->assertTripStillInState($trip, TripState::NEW);
    }

    // Report -------------------------------------------------------------------------------------

    public function test_traveller_files_the_report_of_a_confirmed_trip_which_completes_it(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->actingAs($trip->user)->put(
            route('trip.update', $trip),
            TripForm::reportFor($trip, ['conclusion' => 'Stretnutie prebehlo podľa plánu.', 'travelling_expense_eur' => '25.50'])
        );

        $response->assertRedirect(route('trip.edit', $trip));
        $trip->refresh();
        $this->assertSame(TripState::COMPLETED, $trip->state);
        $this->assertSame('Stretnutie prebehlo podľa plánu.', $trip->conclusion);
        $this->assertSame('25,50', $trip->travellingExpense->amount_eur);
        $this->assertSame(3 * 3, strlen($trip->not_reimbursed_meals));
    }

    public function test_report_needs_a_conclusion(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::reportFor($trip, ['conclusion' => '']));

        $response->assertSessionHasErrors('conclusion');
        $this->assertTripStillInState($trip, TripState::CONFIRMED);
    }

    public function test_meals_ticked_in_the_report_are_recorded_as_not_reimbursed(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->put(
            route('trip.update', $trip),
            TripForm::reportFor($trip, ['b0' => 'on', 'd2' => 'on'])
        );

        // three days, breakfast-lunch-dinner each: breakfast of day 1 and dinner of day 3
        $this->assertSame('100000001', $trip->fresh()->not_reimbursed_meals);
    }

    public static function statesInWhichTheTravellerCannotEdit(): array
    {
        return self::statesExcept(TripState::NEW, TripState::CONFIRMED);
    }

    #[DataProvider('statesInWhichTheTravellerCannotEdit')]
    public function test_traveller_cannot_edit_a_trip_past_the_report(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();
        $placeBefore = $trip->place_start;

        $response = $this->actingAs($trip->user)->put(
            route('trip.update', $trip),
            TripForm::reportFor($trip, ['place_start' => 'Changed afterwards'])
        );

        $response->assertSessionHasErrors('state');
        $this->assertTripStillInState($trip, $state);
        $this->assertSame($placeBefore, $trip->fresh()->place_start);
    }

    // Closing ------------------------------------------------------------------------------------

    public function test_secretariat_closes_a_completed_trip(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $response = $this->asSecretariat()->put(route('trip.close', $trip));

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame(TripState::CLOSED, $trip->fresh()->state);
    }

    public static function statesThatCannotBeClosed(): array
    {
        return self::statesExcept(TripState::COMPLETED);
    }

    #[DataProvider('statesThatCannotBeClosed')]
    public function test_only_a_completed_trip_can_be_closed(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $response = $this->asSecretariat()->put(route('trip.close', $trip));

        $response->assertSessionHasErrors('state');
        $this->assertTripStillInState($trip, $state);
    }

    // Cancellation -------------------------------------------------------------------------------

    public static function statesTheTravellerCanAskToCancel(): array
    {
        return ['NEW' => [TripState::NEW], 'CONFIRMED' => [TripState::CONFIRMED]];
    }

    #[DataProvider('statesTheTravellerCanAskToCancel')]
    public function test_traveller_asks_for_cancellation_with_a_reason(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $response = $this->actingAs($trip->user)
            ->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'Konferencia bola zrušená.']);

        $response->assertRedirect(route('trip.edit', $trip));
        $trip->refresh();
        $this->assertSame(TripState::CANCELLATION_REQUEST, $trip->state);
        $this->assertSame('Konferencia bola zrušená.', $trip->cancellation_reason);
    }

    public static function statesTheTravellerCannotAskToCancel(): array
    {
        return self::statesExcept(TripState::NEW, TripState::CONFIRMED);
    }

    #[DataProvider('statesTheTravellerCannotAskToCancel')]
    public function test_cancellation_cannot_be_requested_once_the_trip_is_reported_or_cancelled(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $response = $this->actingAs($trip->user)
            ->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'Neskoro.']);

        $response->assertSessionHasErrors('state');
        $this->assertTripStillInState($trip, $state);
    }

    public function test_cancellation_request_needs_a_reason(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.request-cancel', $trip), []);

        $response->assertSessionHasErrors('cancellation_reason');
        $this->assertTripStillInState($trip, TripState::NEW);
    }

    public static function statesTheSecretariatCanCancel(): array
    {
        return [
            'NEW' => [TripState::NEW],
            'CONFIRMED' => [TripState::CONFIRMED],
            'CANCELLATION_REQUEST' => [TripState::CANCELLATION_REQUEST],
        ];
    }

    #[DataProvider('statesTheSecretariatCanCancel')]
    public function test_secretariat_cancels_a_trip_that_has_not_been_reported(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $response = $this->asSecretariat()
            ->put(route('trip.cancel', $trip), ['cancellation_reason' => 'Zrušené po dohode.']);

        $response->assertRedirect(route('trip.edit', $trip));
        $trip->refresh();
        $this->assertSame(TripState::CANCELLED, $trip->state);
        $this->assertSame('Zrušené po dohode.', $trip->cancellation_reason);
    }

    public static function statesTheSecretariatCannotCancel(): array
    {
        return self::statesExcept(TripState::NEW, TripState::CONFIRMED, TripState::CANCELLATION_REQUEST);
    }

    #[DataProvider('statesTheSecretariatCannotCancel')]
    public function test_reported_or_cancelled_trip_cannot_be_cancelled(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $response = $this->asSecretariat()->put(route('trip.cancel', $trip), ['cancellation_reason' => 'Neskoro.']);

        $response->assertSessionHasErrors('state');
        $this->assertTripStillInState($trip, $state);
    }

    public function test_cancelling_keeps_the_travellers_reason_when_the_secretariat_gives_none(): void
    {
        $trip = BusinessTrip::factory()->cancellationRequested()->create(['cancellation_reason' => 'Choroba.']);

        $this->asSecretariat()->put(route('trip.cancel', $trip));

        $trip->refresh();
        $this->assertSame(TripState::CANCELLED, $trip->state);
        $this->assertSame('Choroba.', $trip->cancellation_reason);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function test_cancelling_keeps_the_travellers_reason_when_the_secretariat_sends_an_empty_one(string $emptyReason): void
    {
        $trip = BusinessTrip::factory()->cancellationRequested()->create(['cancellation_reason' => 'Choroba.']);

        $this->asSecretariat()->put(route('trip.cancel', $trip), ['cancellation_reason' => $emptyReason]);

        $this->assertSame(TripState::CANCELLED, $trip->refresh()->state);
        $this->assertSame('Choroba.', $trip->cancellation_reason);
    }

    public function test_cancelling_takes_the_trip_out_of_the_countrys_popularity_count(): void
    {
        $trip = BusinessTrip::factory()->create();
        $trip->country->forceFill(['trips_count' => 5])->save();

        $this->asSecretariat()->put(route('trip.cancel', $trip));

        $this->assertSame(4, $trip->country->fresh()->trips_count);
    }

    public function test_creating_a_trip_adds_to_the_countrys_popularity_count(): void
    {
        $traveller = User::factory()->employee()->create();
        $form = TripForm::filledInFor($traveller);
        $countBefore = Country::findOrFail($form['country_id'])->trips_count;

        $this->actingAs($traveller)->post(route('trip.store'), $form);

        $this->assertSame($countBefore + 1, Country::findOrFail($form['country_id'])->trips_count);
    }

    public function test_nobody_can_edit_a_cancelled_trip(): void
    {
        $trip = BusinessTrip::factory()->cancelled()->create();

        $response = $this->asSecretariat()->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, ['country_id' => $trip->country_id, 'place' => 'Changed afterwards'])
        );

        $response->assertSessionHasErrors('state');
        $this->assertNotSame('Changed afterwards', $trip->fresh()->place);
    }

    // Notes --------------------------------------------------------------------------------------

    #[DataProvider('allStates')]
    public function test_traveller_can_leave_a_note_for_the_secretariat_in_any_state(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $response = $this->actingAs($trip->user)
            ->put(route('trip.add-comment', $trip), ['note' => 'Letenku kupujem sám.']);

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame('Letenku kupujem sám.', $trip->fresh()->note);
        $this->assertSame($state, $trip->fresh()->state);
    }

    public function test_the_secretariat_can_leave_a_note_too(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->asSecretariat()->put(route('trip.add-comment', $trip), ['note' => 'Doplňte prosím pozvánku.'])
            ->assertRedirect(route('trip.edit', $trip));

        $this->assertSame('Doplňte prosím pozvánku.', $trip->fresh()->note);
    }

    public function test_an_empty_note_is_refused(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => ''])
            ->assertSessionHasErrors('note');
    }

    // Who may do what ----------------------------------------------------------------------------

    public static function secretariatOnlyActions(): array
    {
        return ['confirm' => ['trip.confirm'], 'cancel' => ['trip.cancel'], 'close' => ['trip.close']];
    }

    #[DataProvider('secretariatOnlyActions')]
    public function test_traveller_cannot_perform_the_secretariats_actions_even_on_own_trip(string $routeName): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($trip->user)
            ->put(route($routeName, $trip), ['sofia_id' => self::NEW_IDENTIFIER, 'cancellation_reason' => 'x']);

        $response->assertForbidden();
        $this->assertTripStillInState($trip, TripState::NEW);
    }

    public static function actionsOnATrip(): array
    {
        return [
            'open' => ['get', 'trip.edit'],
            'edit' => ['put', 'trip.update'],
            'note' => ['put', 'trip.add-comment'],
            'request cancellation' => ['put', 'trip.request-cancel'],
            'trip form' => ['get', 'trip.form'],
            'document' => ['post', 'trip.documents.issue'],
            'attachment' => ['get', 'trip.attachment'],
        ];
    }

    #[DataProvider('actionsOnATrip')]
    public function test_traveller_cannot_touch_somebody_elses_trip(string $method, string $routeName): void
    {
        $trip = BusinessTrip::factory()->create();
        $stranger = User::factory()->employee()->create();

        $response = $this->actingAs($stranger)->{$method}(route($routeName, ['trip' => $trip, 'fileType' => 0]));

        $response->assertForbidden();
    }

    // The refusal comes from the role middleware of the route group (there is no 'auth' middleware); confirm, cancel
    // and close have no policy and rely on that group alone, so this must fail if the group is ever loosened.
    // Since QA 13. 12. the refused guest is sent to log in instead of getting a bare 403.
    // A form sent after the login expired is told so (2D.1: since Laravel 13 a browser's same-origin form passes
    // the CSRF check, so it no longer ends on the "page expired" page) and comes back to the form after logging in.
    #[DataProvider('actionsOnATrip')]
    public function test_guest_cannot_touch_a_trip(string $method, string $routeName): void
    {
        $trip = BusinessTrip::factory()->create();
        $formPage = route('trip.edit', $trip);

        $response = $this->from($formPage)->{$method}(route($routeName, ['trip' => $trip, 'fileType' => 0]));

        $sentForm = $method !== 'get';
        $response->assertRedirect(route('homepage'))
            ->assertSessionHas('warning', $sentForm ? Handler::LOGIN_EXPIRED_FORM_KEPT : Handler::LOG_IN_FIRST);
        if ($sentForm) {
            $response->assertSessionHas('url.intended', $formPage);
        }
        $this->assertGuest();
    }

    // Who processes trips cancels the trip of somebody else directly.
    public function test_cancellation_is_requested_by_the_traveller_not_by_the_secretariat(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->asSecretariat()
            ->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'x']);

        $response->assertForbidden();
    }

    // --------------------------------------------------------------------------------------------

    private function asSecretariat(): static
    {
        return $this->actingAs(User::factory()->secretariat()->create());
    }

    private function assertTripStillInState(BusinessTrip $trip, TripState $expectedState): void
    {
        $this->assertSame($expectedState, $trip->fresh()->state);
    }
}
