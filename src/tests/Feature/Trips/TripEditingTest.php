<?php

namespace Tests\Feature\Trips;

use App\Enums\PritomnostUserStatus;
use App\Enums\TripState;
use App\Enums\UserType;
use App\Models\AuditEntry;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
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
    /** The second submit button of the secretariat's edit form: save and file the traveller's report. */
    private const FILE_REPORT = 'file_report';

    /** The report form of a foreign trip always sends an amount in foreign currency for every expense. */
    private const EMPTY_FOREIGN_AMOUNTS = [
        'travelling_expense_foreign' => '', 'accommodation_expense_foreign' => '', 'insurance_expense_foreign' => '',
        'other_expense_foreign' => '', 'participation_expense_foreign' => '', 'advance_expense_foreign' => '',
    ];

    // Traveller ----------------------------------------------------------------------------------

    public function test_traveller_edits_a_new_trip_and_completes_their_profile_with_it(): void
    {
        $trip = BusinessTrip::factory()->for(User::factory()->employee()->create(['department' => '']))->create();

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
            'datetime_border_crossing_start' => $crossedOut->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_border_crossing_end' => $crossedBack->format(TripForm::DATETIME_LOCAL_FORMAT),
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

    public function test_a_foreign_report_may_leave_out_the_foreign_currency_fields(): void
    {
        $trip = BusinessTrip::factory()->foreign()->confirmed()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));

        $response->assertSessionHasNoErrors();
        $this->assertSame(TripState::COMPLETED, $trip->fresh()->state);
        $this->assertNull($trip->fresh()->travellingExpense->amount_foreign);
        $this->assertNull($trip->fresh()->accommodationExpense->amount_foreign);
    }

    public function test_a_report_without_the_expense_estimate_field_is_filed(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $report = TripForm::reportFor($trip);
        unset($report['expense_estimation']);

        $this->actingAs($trip->user)->put(route('trip.update', $trip), $report)->assertSessionHasNoErrors();

        $this->assertSame(TripState::COMPLETED, $trip->fresh()->state);
        $this->assertNull($trip->fresh()->expense_estimation);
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

    public function test_editing_cannot_stretch_a_trip_over_more_than_a_year(): void
    {
        $trip = BusinessTrip::factory()->create();

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip), $this->fullFormFor($trip, [
            'datetime_start' => '0206-11-30T07:00',
        ]));

        $response->assertSessionHasErrors('datetime_end');
        $this->assertNotSame(206, $trip->fresh()->datetime_start->year);
    }

    // Secretariat --------------------------------------------------------------------------------

    public function test_secretariat_edits_a_new_trip_and_completes_the_travellers_profile_not_its_own(): void
    {
        $secretariat = User::factory()->secretariat()->create(['department' => 'KAI']);
        $trip = BusinessTrip::factory()->for(User::factory()->employee()->create(['department' => '']))->create();

        $response = $this->actingAs($secretariat)->put(route('trip.update', $trip), $this->fullFormFor($trip, [
            'place' => 'Žilina', 'department' => 'KI',
        ]));

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame('Žilina', $trip->fresh()->place);
        $this->assertSame('KI', $trip->user->fresh()->department);
        $this->assertSame('KAI', $secretariat->fresh()->department);
        $this->assertSame(TripState::NEW, $trip->fresh()->state);
    }

    // The window for the start of a trip guards only new trips: old ones stay editable.
    public function test_secretariat_still_edits_a_trip_from_years_ago(): void
    {
        $start = now()->subYears(2)->setTime(8, 0);
        $trip = BusinessTrip::factory()->create(['datetime_start' => $start, 'datetime_end' => $start->copy()->addDays(2)]);

        $response = $this->asSecretariatEdit($trip, ['place' => 'Žilina']);

        $response->assertSessionHasNoErrors();
        $this->assertSame('Žilina', $trip->fresh()->place);
    }

    public function test_a_correction_keeps_the_contributions_the_changed_type_no_longer_shows(): void
    {
        $student = User::factory()->student()->create();
        $trip = BusinessTrip::factory()->for($student)->confirmed()->create();
        $trip->contributions()->attach(1, ['detail' => 'prednáška']);
        $student->update(['user_type' => UserType::PHD_STUDENT]);

        $this->asSecretariatEdit($trip->fresh(), [])->assertSessionHasNoErrors();

        $this->assertSame('prednáška', $trip->fresh()->contributions->sole()->pivot->detail);
    }

    public function test_secretariat_corrects_the_expenses_of_a_completed_trip(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())->put(
            route('trip.update', $trip),
            $this->fullFormFor($trip, ['conclusion' => 'Upravené.', 'travelling_expense_eur' => '99.90'])
        );

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame('99,90', $trip->fresh()->travellingExpense->amount_eur);
        $this->assertSame(TripState::COMPLETED, $trip->fresh()->state);
    }

    public function test_secretariat_moving_a_trip_abroad_moves_it_between_the_countries_counts(): void
    {
        $trip = BusinessTrip::factory()->create();
        $home = $trip->country;
        $home->forceFill(['trips_count' => 3])->save();
        $abroad = BusinessTrip::factory()->foreign()->make()->country;
        $abroad->forceFill(['trips_count' => 0])->save();

        $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.update', $trip), $this->fullFormFor($trip, ['country_id' => $abroad->id]));

        $this->assertSame(2, $home->fresh()->trips_count);
        $this->assertSame(1, $abroad->fresh()->trips_count);
    }

    public function test_the_traveller_moving_a_planned_trip_abroad_moves_it_between_the_countries_counts(): void
    {
        $trip = BusinessTrip::factory()->create();
        $home = $trip->country;
        $home->forceFill(['trips_count' => 3])->save();
        $abroad = BusinessTrip::factory()->foreign()->make()->country;
        $abroad->forceFill(['trips_count' => 0])->save();

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, ['country_id' => $abroad->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($abroad->id, $trip->fresh()->country_id);
        $this->assertSame(2, $home->fresh()->trips_count);
        $this->assertSame(1, $abroad->fresh()->trips_count);
    }

    public function test_a_save_that_keeps_the_country_keeps_its_count(): void
    {
        $trip = BusinessTrip::factory()->create();
        $trip->country->forceFill(['trips_count' => 0])->save();

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, ['country_id' => (string) $trip->country_id]))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $trip->country->fresh()->trips_count);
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

    public function test_secretariat_corrects_a_confirmed_trip_before_the_report_is_written(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $earlierStart = $trip->datetime_start->copy()->subDay();

        $response = $this->asSecretariatEdit($trip, [
            'datetime_start' => $earlierStart->format(TripForm::DATETIME_LOCAL_FORMAT),
            'conclusion' => '',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertEquals($earlierStart, $trip->fresh()->datetime_start);
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $this->assertNull($trip->fresh()->conclusion);
    }

    public function test_the_report_of_a_completed_trip_cannot_be_emptied(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();
        $conclusionBefore = $trip->conclusion;

        $this->asSecretariatEdit($trip, ['conclusion' => ''])->assertSessionHasErrors('conclusion');

        $this->assertSame($conclusionBefore, $trip->fresh()->conclusion);
    }

    public function test_secretariat_saving_a_confirmed_trip_does_not_file_the_report(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->asSecretariatEdit($trip, ['conclusion' => 'Rozpracované.'])->assertRedirect(route('trip.edit', $trip));

        $this->assertSame('Rozpracované.', $trip->fresh()->conclusion);
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
    }

    public function test_secretariat_files_the_report_on_behalf_of_the_traveller(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $response = $this->asSecretariatEdit($trip, [
            self::FILE_REPORT => '1', 'conclusion' => 'Správa podaná sekretariátom.', 'travelling_expense_eur' => '12.40',
        ]);

        $response->assertRedirect(route('trip.edit', $trip));
        $trip->refresh();
        $this->assertSame(TripState::COMPLETED, $trip->state);
        $this->assertSame('Správa podaná sekretariátom.', $trip->conclusion);
        $this->assertSame('12,40', $trip->travellingExpense->amount_eur);
    }

    public function test_the_secretariat_files_its_own_trip_report_and_closes_the_trip(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $trip = BusinessTrip::factory()->for($secretariat)->confirmed()->create();

        $this->actingAs($secretariat)
            ->put(route('trip.update', $trip), $this->fullFormFor($trip, [self::FILE_REPORT => '1', 'conclusion' => 'Moja správa.']));
        $this->actingAs($secretariat)->put(route('trip.close', $trip));

        $this->assertSame(TripState::CLOSED, $trip->fresh()->state);
    }

    public function test_filing_the_report_needs_a_conclusion(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->asSecretariatEdit($trip, [self::FILE_REPORT => '1', 'conclusion' => ''])->assertSessionHasErrors('conclusion');

        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
    }

    public static function statesWithoutAReportToFile(): array
    {
        return ['NEW' => [TripState::NEW], 'COMPLETED' => [TripState::COMPLETED], 'CANCELLATION_REQUEST' => [TripState::CANCELLATION_REQUEST]];
    }

    #[DataProvider('statesWithoutAReportToFile')]
    public function test_a_report_can_be_filed_only_for_a_confirmed_trip(TripState $state): void
    {
        $trip = BusinessTrip::factory()->inState($state)->create();

        $this->asSecretariatEdit($trip, [self::FILE_REPORT => '1', 'conclusion' => 'x'])->assertSessionHasErrors('state');

        $this->assertSame($state, $trip->fresh()->state);
    }

    public function test_a_refused_state_change_is_explained_on_the_page(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->from(route('trip.edit', $trip))->followingRedirects()
            ->asSecretariatEdit($trip, [self::FILE_REPORT => '1', 'conclusion' => 'x'])
            ->assertSee('Správu možno podať len pri potvrdenej ceste.');
    }

    public function test_pressing_enter_in_the_form_saves_without_filing_the_report(): void
    {
        $html = $this->actingAs(User::factory()->secretariat()->create())
            ->get(route('trip.edit', BusinessTrip::factory()->confirmed()->create()))
            ->getContent();

        // Implicit submission (Enter in a text field) uses the first submit button of the form.
        $form = substr($html, strpos($html, 'action="'.route('trip.update', BusinessTrip::first()).'"'));
        preg_match('/<button\b[^>]*>/', $form, $firstButton);
        $this->assertStringNotContainsString('name="'.self::FILE_REPORT.'"', $firstButton[0]);
    }

    public function test_the_edit_form_offers_the_secretariat_to_file_the_report_of_a_confirmed_trip_only(): void
    {
        $secretariat = User::factory()->secretariat()->create();

        $this->actingAs($secretariat)->get(route('trip.edit', BusinessTrip::factory()->confirmed()->create()))
            ->assertSee('name="'.self::FILE_REPORT.'"', false);
        $this->actingAs($secretariat)->get(route('trip.edit', BusinessTrip::factory()->completed()->create()))
            ->assertDontSee('name="'.self::FILE_REPORT.'"', false);
    }

    public function test_secretariat_corrects_a_closed_trip_and_the_history_says_who_and_what(): void
    {
        $trip = BusinessTrip::factory()->closed()->create();
        $secretariat = User::factory()->secretariat()->create();

        $this->actingAs($secretariat)
            ->put(route('trip.update', $trip), $this->fullFormFor($trip, ['place_start' => 'Opravené po spracovaní', 'conclusion' => 'x']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Opravené po spracovaní', $trip->fresh()->place_start);
        $this->assertSame(TripState::CLOSED, $trip->fresh()->state);
        $entry = AuditEntry::whereMorphedTo('auditable', $trip)->where('column_name', 'place_start')->sole();
        $this->assertTrue($entry->user->is($secretariat));
        $this->assertSame([$trip->place_start, 'Opravené po spracovaní'], [$entry->old_value, $entry->new_value]);
    }

    public function test_the_traveller_cannot_change_a_closed_trip(): void
    {
        $trip = BusinessTrip::factory()->closed()->create();
        $placeBefore = $trip->place_start;

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), $this->fullFormFor($trip, ['place_start' => 'Zmenené po spracovaní']))
            ->assertSessionHasErrors('state');

        $this->assertSame($placeBefore, $trip->fresh()->place_start);
    }

    public function test_secretariat_cannot_change_a_cancelled_trip(): void
    {
        $trip = BusinessTrip::factory()->create(['state' => TripState::CANCELLED]);
        $placeBefore = $trip->place_start;

        $this->asSecretariatEdit($trip, ['place_start' => 'Zmenené po storne'])->assertSessionHasErrors('state');

        $this->assertSame($placeBefore, $trip->fresh()->place_start);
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

    public function test_a_confirmation_without_the_attendance_field_treats_it_as_empty(): void
    {
        $extern = User::factory()->extern()->create(['personal_id_dochadzka' => 4711]);
        $trip = BusinessTrip::factory()->for($extern)->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $this->assertNull($extern->fresh()->personal_id_dochadzka);
    }

    public function test_a_traveller_outside_pritomnost_is_confirmed_without_an_attendance_number(): void
    {
        $extern = User::factory()->extern()->create(['personal_id_dochadzka' => 4711]);
        $trip = BusinessTrip::factory()->for($extern)->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042', 'dochadzka_id' => '']);

        $response->assertSessionHasNoErrors();
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $this->assertNull($extern->fresh()->personal_id_dochadzka);
        $response->assertSessionHas('warning',
            'Cestujúci nie je prepojený s Dochádzkou, neprítomnosť počas cesty sa do nej nezapíše.');
        $this->assertSame(0, PritomnostAbsence::count());
    }

    public function test_confirming_the_trip_of_a_phd_student_stores_the_attendance_number(): void
    {
        $student = User::factory()->phdStudent()->create();
        $trip = BusinessTrip::factory()->for($student)->create();
        PritomnostUser::factory()->create(['personal_id' => '90012345']);

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042', 'dochadzka_id' => '90012345']);

        $response->assertSessionHasNoErrors();
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $this->assertSame(90012345, $student->fresh()->personal_id_dochadzka);
    }

    public function test_confirming_shows_whom_the_attendance_number_belongs_to(): void
    {
        $student = User::factory()->phdStudent()->create();
        $trip = BusinessTrip::factory()->for($student)->create();
        PritomnostUser::factory()->create(['personal_id' => '90012345', 'name' => 'Ján', 'surname' => 'Novák']);

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042', 'dochadzka_id' => '90012345']);

        $response->assertSessionHas('warning', 'Osobné číslo 90012345 patrí v Dochádzke osobe Ján Novák.');
    }

    public function test_confirming_with_the_number_of_a_disabled_attendance_account_warns(): void
    {
        $student = User::factory()->phdStudent()->create();
        $trip = BusinessTrip::factory()->for($student)->create();
        PritomnostUser::factory()->create([
            'personal_id' => '90012345', 'name' => 'Ján', 'surname' => 'Novák', 'status' => PritomnostUserStatus::DISABLED,
        ]);

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042', 'dochadzka_id' => '90012345']);

        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $response->assertSessionHas('warning', 'Osobné číslo 90012345 patrí v Dochádzke osobe Ján Novák.'
            .' Pozor: tento účet je v Dochádzke vypnutý, neprítomnosť sa vo výkaze stravného neprejaví.');
    }

    public function test_confirming_the_trip_of_an_employee_names_nobody(): void
    {
        $trip = BusinessTrip::factory()->for(User::factory()->employee()->create())->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        $response->assertSessionMissing('warning');
        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
    }

    public function test_an_attendance_number_unknown_to_pritomnost_is_refused(): void
    {
        $student = User::factory()->phdStudent()->create();
        $trip = BusinessTrip::factory()->for($student)->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042', 'dochadzka_id' => '90012345']);

        $response->assertSessionHasErrors(['dochadzka_id' => 'Osobné číslo 90012345 v Dochádzke neexistuje. Ak cestujúci v Dochádzke nie je, nechajte pole prázdne.']);
        $this->assertSame(TripState::NEW, $trip->fresh()->state);
        $this->assertNull($student->fresh()->personal_id_dochadzka);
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
            'datetime_start' => $trip->datetime_start->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $trip->datetime_end->format(TripForm::DATETIME_LOCAL_FORMAT),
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
        return $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('trip.update', $trip), $this->fullFormFor($trip, $overrides));
    }
}
