<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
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

        $this->actingAs(User::factory()->admin()->create())->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, [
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
            ->assertSee('Chýba vám ŠPP prvok? Napíšte sekretariátu.');
    }
}
