<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Editing an existing trip: what the traveller and the secretariat may change in which state.
 */
class TripEditingTest extends DatabaseTestCase
{
    private const DATETIME_LOCAL_FORMAT = 'Y-m-d\TH:i';

    /** The report form of a foreign trip always sends an amount in foreign currency for every expense. */
    private const EMPTY_FOREIGN_AMOUNTS = [
        'travelling_expense_foreign' => '', 'accommodation_expense_foreign' => '', 'insurance_expense_foreign' => '',
        'other_expense_foreign' => '', 'participation_expense_foreign' => '', 'advance_expense_foreign' => '',
    ];

    // Traveller ----------------------------------------------------------------------------------

    public function test_traveller_edits_a_new_trip_and_their_profile_with_it(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), $this->fullFormFor($trip, [
            'place' => 'Žilina', 'department' => 'KI',
        ]));

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame('Žilina', $trip->fresh()->place);
        $this->assertSame('KI', $trip->user->fresh()->department);
        $this->assertSame(TripState::NEW, $trip->fresh()->state);
    }

    public function test_traveller_moving_a_new_trip_abroad_makes_it_foreign(): void
    {
        $trip = BusinessTrip::factory()->create();
        $abroad = BusinessTrip::factory()->foreign()->make()->country_id;

        $this->actingAs($trip->user)->put(route('trip.update', $trip), $this->fullFormFor($trip, ['country_id' => $abroad]));

        $this->assertSame($abroad, $trip->fresh()->country_id);
        $this->assertTrue($trip->fresh()->type->value === 1);
    }

    public function test_the_report_of_a_foreign_trip_records_border_crossings_and_the_advance(): void
    {
        $trip = BusinessTrip::factory()->foreign()->confirmed()->create();
        $crossedOut = $trip->datetime_start->copy()->addHours(3);
        $crossedBack = $trip->datetime_end->copy()->subHours(2);

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, [
            'datetime_border_crossing_start' => $crossedOut->format(self::DATETIME_LOCAL_FORMAT),
            'datetime_border_crossing_end' => $crossedBack->format(self::DATETIME_LOCAL_FORMAT),
            'advance_expense_eur' => '100',
            'advance_expense_foreign' => 'CZK 2500',
        ] + self::EMPTY_FOREIGN_AMOUNTS));

        $trip->refresh();
        $response->assertSessionHasNoErrors();
        $this->assertSame(TripState::COMPLETED, $trip->state);
        $this->assertEquals($crossedOut, $trip->datetime_border_crossing_start);
        $this->assertEquals($crossedBack, $trip->datetime_border_crossing_end);
        $this->assertSame(['100', 'CZK 2500'], [$trip->advanceExpense->amount_eur, $trip->advanceExpense->amount_foreign]);
    }

    // Known defect: a foreign report without one of the foreign-currency fields is not a validation error but
    // an exception, swallowed into a generic "could not be updated" message (BusinessTripController::createOrUpdateExpenses).
    public function test_a_foreign_report_missing_a_foreign_currency_field_fails_with_a_generic_message(): void
    {
        $trip = BusinessTrip::factory()->foreign()->confirmed()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('message', 'Údaje o ceste neboli kvôli chybe aktualizované. Skúste to neskôr, prosím.');
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
    }

    public function test_an_expense_marked_as_not_to_be_reimbursed_is_recorded_so(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, [
            'accommodation_expense_eur' => '80', 'accommodation_expense_not_reimburse' => 'on',
        ]));

        $this->assertFalse($trip->fresh()->accommodationExpense->reimburse);
        $this->assertTrue($trip->fresh()->travellingExpense->reimburse);
    }

    public function test_declining_all_meal_allowances_is_recorded(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, ['no_meals_reimbursed' => 'on']));

        $this->assertFalse($trip->fresh()->meals_reimbursement);
    }

    // Secretariat --------------------------------------------------------------------------------

    public function test_secretariat_edits_a_new_trip_and_the_travellers_profile_not_its_own(): void
    {
        $secretariat = User::factory()->admin()->create(['department' => 'KAI']);
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($secretariat)->put(route('trip.update', $trip), $this->fullFormFor($trip, [
            'place' => 'Žilina', 'department' => 'KI',
        ]));

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame('Žilina', $trip->fresh()->place);
        $this->assertSame('KI', $trip->user->fresh()->department);
        $this->assertSame('KAI', $secretariat->fresh()->department);
        $this->assertSame(TripState::NEW, $trip->fresh()->state);
    }

    public function test_secretariat_corrects_the_expenses_of_a_completed_trip(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $response = $this->actingAs(User::factory()->admin()->create())->put(
            route('trip.update', $trip),
            $this->fullFormFor($trip, ['conclusion' => 'Upravené.', 'travelling_expense_eur' => '99.90'])
        );

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame('99.90', $trip->fresh()->travellingExpense->amount_eur);
        $this->assertSame(TripState::COMPLETED, $trip->fresh()->state);
    }

    public function test_secretariat_moving_a_trip_abroad_moves_it_between_the_countries_counts(): void
    {
        $trip = BusinessTrip::factory()->create();
        $home = $trip->country;
        $home->forceFill(['trips_count' => 3])->save();
        $abroad = BusinessTrip::factory()->foreign()->make()->country;
        $abroad->forceFill(['trips_count' => 0])->save();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('trip.update', $trip), $this->fullFormFor($trip, ['country_id' => $abroad->id]));

        $this->assertSame(2, $home->fresh()->trips_count);
        $this->assertSame(1, $abroad->fresh()->trips_count);
    }

    public function test_secretariat_removes_the_conference_fee_by_unticking_it(): void
    {
        $trip = BusinessTrip::factory()->create();
        $this->asSecretariatEdit($trip, [
            'conference_fee' => 'on', 'organiser_name' => 'ACM', 'organiser_address' => 'New York',
            'organiser_iban' => 'SK3112000000198742637541', 'amount' => 'EUR 350',
        ]);
        $this->assertNotNull($trip->fresh()->conferenceFee);

        $this->asSecretariatEdit($trip, []);

        $this->assertNull($trip->fresh()->conference_fee_id);
    }

    // Known defect (#215, audit C1): once the traveller is back, the secretariat cannot save any change
    // (e.g. corrected dates) without also writing the report's conclusion.
    public function test_secretariat_cannot_correct_a_confirmed_trip_without_a_conclusion(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $startBefore = $trip->datetime_start;

        $response = $this->asSecretariatEdit($trip, [
            'datetime_start' => $trip->datetime_start->copy()->subDay()->format(self::DATETIME_LOCAL_FORMAT),
            'conclusion' => '',
        ]);

        $response->assertSessionHasErrors('conclusion');
        $this->assertEquals($startBefore, $trip->fresh()->datetime_start);
    }

    // Known defect (audit 9.10, task 1.3.7): the secretariat's edit saves the report but never completes a
    // confirmed trip, so a trip on the secretariat's own account, or one reported on behalf of a traveller,
    // stays "Potvrdená" forever.
    public function test_secretariat_filing_the_report_saves_it_but_does_not_complete_the_trip(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->asSecretariatEdit($trip, ['conclusion' => 'Správa od sekretariátu.']);

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame('Správa od sekretariátu.', $trip->fresh()->conclusion);
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
    }

    // Known defect (audit C4): a closed trip, already accounted for, can still be changed.
    public function test_secretariat_can_still_change_a_closed_trip(): void
    {
        $trip = BusinessTrip::factory()->closed()->create();

        $this->asSecretariatEdit($trip, ['place_start' => 'Zmenené po uzavretí', 'conclusion' => 'x']);

        $this->assertSame('Zmenené po uzavretí', $trip->fresh()->place_start);
        $this->assertSame(TripState::CLOSED, $trip->fresh()->state);
    }

    public static function statesBeforeTheReturn(): array
    {
        return ['NEW' => [TripState::NEW], 'CANCELLATION_REQUEST' => [TripState::CANCELLATION_REQUEST]];
    }

    #[DataProvider('statesBeforeTheReturn')]
    public function test_before_the_return_the_secretariat_edits_without_report_data(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $this->asSecretariatEdit($trip, ['place' => 'Prešov']);

        $this->assertSame('Prešov', $trip->fresh()->place);
        $this->assertNull($trip->fresh()->travelling_expense_id);
        $this->assertSame($state, $trip->fresh()->state);
    }

    // Confirmation of travellers outside the staff -----------------------------------------------

    public function test_confirming_the_trip_of_a_phd_student_asks_for_the_attendance_number(): void
    {
        $student = User::factory()->phdStudent()->create();
        $trip = BusinessTrip::factory()->for($student)->create();

        $response = $this->actingAs(User::factory()->admin()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        $response->assertSessionHasErrors('dochadzka_id');
        $this->assertSame(TripState::NEW, $trip->fresh()->state);
    }

    public function test_confirming_the_trip_of_a_phd_student_stores_the_attendance_number(): void
    {
        $this->markTestIncomplete(
            'users.personal_id_dochadzka exists in production but in no migration (task 0.4), '
            .'so this cannot run on a database built from the migrations.'
        );
    }

    // --------------------------------------------------------------------------------------------

    /**
     * Everything the edit form sends for the trip, as the secretariat sees it: personal data, trip data,
     * the report part and the identifier.
     */
    private function fullFormFor(BusinessTrip $trip, array $overrides = []): array
    {
        return TripForm::filledInFor($trip->user, $overrides + [
            'country_id' => $trip->country_id,
            'place' => $trip->place,
            'place_start' => $trip->place_start,
            'place_end' => $trip->place_end,
            'datetime_start' => $trip->datetime_start->format(self::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $trip->datetime_end->format(self::DATETIME_LOCAL_FORMAT),
            'transport_id' => $trip->transport_id,
            'trip_purpose_id' => $trip->trip_purpose_id,
            'spp_symbol_id' => $trip->spp_symbol_id,
            'sofia_id' => $trip->sofia_id,
            'conclusion' => $trip->conclusion ?? 'Správa.',
            'expense_estimation' => '',
        ]);
    }

    private function asSecretariatEdit(BusinessTrip $trip, array $overrides): TestResponse
    {
        return $this->actingAs(User::factory()->admin()->create())
            ->put(route('trip.update', $trip), $this->fullFormFor($trip, $overrides));
    }
}
