<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\Reimbursement;
use App\Models\SppSymbol;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * A trip is paid from an SPP symbol, or it is "bez náhrady" (without reimbursement) and needs none.
 */
class TripWithoutReimbursementTest extends DatabaseTestCase
{
    private const WITHOUT_REIMBURSEMENT = 'without_reimbursement';

    public function test_a_trip_without_reimbursement_needs_no_spp_symbol(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            self::WITHOUT_REIMBURSEMENT => '1', 'spp_symbol_id' => '',
        ]));

        $response->assertSessionHasNoErrors();
        $trip = BusinessTrip::sole();
        $this->assertTrue($trip->without_reimbursement);
        $this->assertNull($trip->spp_symbol_id);
    }

    public function test_a_trip_with_reimbursement_still_needs_an_spp_symbol(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, ['spp_symbol_id' => '']))
            ->assertSessionHasErrors('spp_symbol_id');

        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_an_ordinary_trip_is_with_reimbursement(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $this->assertFalse(BusinessTrip::sole()->without_reimbursement);
    }

    public function test_a_trip_without_reimbursement_drops_an_spp_symbol_sent_with_it(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [self::WITHOUT_REIMBURSEMENT => '1']));

        $this->assertNull(BusinessTrip::sole()->spp_symbol_id);
    }

    public function test_the_traveller_switches_a_new_trip_to_without_reimbursement(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id, self::WITHOUT_REIMBURSEMENT => '1', 'spp_symbol_id' => '',
        ]))->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertTrue($trip->without_reimbursement);
        $this->assertNull($trip->spp_symbol_id);
    }

    public function test_the_secretariat_switches_a_trip_back_to_with_reimbursement(): void
    {
        $trip = BusinessTrip::factory()->create(['without_reimbursement' => true, 'spp_symbol_id' => null]);

        $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id, 'sofia_id' => $trip->sofia_id,
        ]))->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertFalse($trip->without_reimbursement);
        $this->assertNotNull($trip->spp_symbol_id);
    }

    public function test_existing_trips_are_with_reimbursement_and_otherwise_untouched_by_the_new_column(): void
    {
        $this->assertTrue(Schema::hasColumn('business_trips', self::WITHOUT_REIMBURSEMENT));
        $this->assertFalse(BusinessTrip::factory()->create()->fresh()->without_reimbursement);
    }

    public function test_the_new_trip_form_offers_the_choice(): void
    {
        $this->actingAs(User::factory()->employee()->create())->get(route('trip.create'))
            ->assertSee('name="'.self::WITHOUT_REIMBURSEMENT.'"', false)
            ->assertSee('Chýba Vám ŠPP prvok? Napíšte sekretariátu.');
    }

    public function test_a_trip_without_reimbursement_needs_no_iban_and_stores_an_empty_one(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            self::WITHOUT_REIMBURSEMENT => '1', 'iban' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('', BusinessTrip::sole()->iban);
    }

    public function test_an_iban_sent_with_a_trip_without_reimbursement_is_ignored(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            self::WITHOUT_REIMBURSEMENT => '1', 'storeIban' => 'on',
        ]));

        $this->assertSame('', BusinessTrip::sole()->iban);
        $this->assertNotSame(TripForm::filledInFor($traveller)['iban'], $traveller->fresh()->iban);
    }

    public function test_an_ordinary_trip_still_needs_an_iban(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, ['iban' => '']))
            ->assertSessionHasErrors('iban');
    }

    public function test_reimbursement_and_conference_fee_sent_with_a_trip_without_reimbursement_are_not_stored(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            self::WITHOUT_REIMBURSEMENT => '1',
            'reimbursement' => 'on',
            'reimbursement_spp_symbol_id' => SppSymbol::factory()->active()->create()->id,
            'reimbursement_date' => '2030-01-01',
            'conference_fee' => 'on',
            'organiser_name' => 'Org', 'organiser_address' => 'Adresa 1', 'organiser_iban' => 'SK3112000000198742637541',
            'amount' => 'EUR 100',
        ]))->assertSessionHasNoErrors();

        $trip = BusinessTrip::sole();
        $this->assertNull($trip->reimbursement_id);
        $this->assertNull($trip->conference_fee_id);
        $this->assertSame(0, Reimbursement::count());
        $this->assertSame(0, ConferenceFee::count());
    }

    public function test_switching_a_new_trip_to_without_reimbursement_removes_its_reimbursement_and_conference_fee(): void
    {
        $trip = BusinessTrip::factory()->create([
            'reimbursement_id' => Reimbursement::factory()->create(['spp_symbol_id' => SppSymbol::factory()->create()->id])->id,
            'conference_fee_id' => ConferenceFee::factory()->create()->id,
        ]);

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id, self::WITHOUT_REIMBURSEMENT => '1',
        ]))->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertNull($trip->reimbursement_id);
        $this->assertNull($trip->conference_fee_id);
        $this->assertSame(0, Reimbursement::count());
        $this->assertSame(0, ConferenceFee::count());
    }

    public function test_the_traveller_files_the_report_of_a_trip_without_reimbursement_with_a_conclusion_only(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create(['without_reimbursement' => true, 'spp_symbol_id' => null]);

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, [
            'travelling_expense_eur' => '25', 'b0' => 'on',
        ]))->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertSame(TripState::COMPLETED, $trip->state);
        $this->assertNull($trip->travelling_expense_id);
        $this->assertNull($trip->accommodation_expense_id);
        $this->assertNull($trip->insurance_expense_id);
        $this->assertNull($trip->other_expense_id);
        $this->assertNull($trip->participation_expense_id);
        $this->assertNull($trip->not_reimbursed_meals);
        $this->assertFalse($trip->meals_reimbursement);
        $this->assertSame('Cesta splnila svoj účel.', $trip->conclusion);
    }

    public function test_the_conclusion_of_a_trip_without_reimbursement_is_still_required(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create(['without_reimbursement' => true, 'spp_symbol_id' => null]);

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, ['conclusion' => '']))
            ->assertSessionHasErrors('conclusion');
    }

    public function test_the_secretariat_files_the_report_of_a_trip_without_reimbursement_with_no_expenses(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create(['without_reimbursement' => true, 'spp_symbol_id' => null]);

        $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id, 'sofia_id' => $trip->sofia_id, self::WITHOUT_REIMBURSEMENT => '1',
            'conclusion' => 'Hotovo.', 'file_report' => '1',
        ]))->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertSame(TripState::COMPLETED, $trip->state);
        $this->assertNull($trip->travelling_expense_id);
        $this->assertNull($trip->not_reimbursed_meals);
        $this->assertFalse($trip->meals_reimbursement);
    }

    public function test_the_report_form_of_a_trip_without_reimbursement_has_no_expenses_or_meals_but_a_conclusion(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create(['without_reimbursement' => true, 'spp_symbol_id' => null]);

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertDontSee('name="travelling_expense_eur"', false)
            ->assertDontSee('name="b0"', false)
            ->assertSee('name="conclusion"', false);
    }

    public function test_the_report_form_of_an_ordinary_trip_still_has_expenses_and_meals(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))
            ->assertSee('name="travelling_expense_eur"', false)
            ->assertSee('name="b0"', false);
    }

    public function test_the_secretariat_switching_a_reported_trip_to_without_reimbursement_drops_its_meal_claims(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();
        $this->assertNotNull($trip->not_reimbursed_meals);

        $this->asSecretariatEditing($trip, [self::WITHOUT_REIMBURSEMENT => '1', 'b0' => 'on', 'travelling_expense_eur' => '99'])
            ->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertTrue($trip->without_reimbursement);
        $this->assertNull($trip->not_reimbursed_meals);
        $this->assertFalse($trip->meals_reimbursement);
        $this->assertNotSame('99', $trip->travellingExpense?->amount_eur);
    }

    public function test_the_secretariat_switching_a_reported_trip_back_takes_the_expenses_sent_with_it(): void
    {
        $trip = BusinessTrip::factory()->completed()->create(['without_reimbursement' => true, 'spp_symbol_id' => null]);

        $this->asSecretariatEditing($trip, ['travelling_expense_eur' => '42.50', 'b0' => 'on'])->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertFalse($trip->without_reimbursement);
        $this->assertSame('42,50', $trip->travellingExpense->amount_eur, 'kept in one form since QA 13. 12.');
        $this->assertStringStartsWith('1', $trip->not_reimbursed_meals);
    }

    public function test_only_a_plain_yes_or_no_is_accepted_for_the_choice(): void
    {
        $traveller = User::factory()->employee()->create();

        // exclude_if on the SPP symbol relies on the boolean rule: values like "on" must not slip through
        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            self::WITHOUT_REIMBURSEMENT => 'on', 'spp_symbol_id' => '',
        ]))->assertSessionHasErrors(self::WITHOUT_REIMBURSEMENT);

        $this->assertSame(0, BusinessTrip::count());
    }

    private function asSecretariatEditing(BusinessTrip $trip, array $overrides): TestResponse
    {
        return $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, $overrides + [
            'country_id' => $trip->country_id,
            'sofia_id' => $trip->sofia_id,
            'conclusion' => $trip->conclusion ?? 'Správa.',
            'expense_estimation' => '',
        ]));
    }
}
