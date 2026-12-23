<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

class CreateTripAuthorizationTest extends DatabaseTestCase
{
    public function test_traveller_creates_a_trip_for_themselves(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $trip = BusinessTrip::sole();
        $this->assertTrue($trip->user->is($traveller));
        $this->assertSame(TripState::NEW, $trip->state);
    }

    public function test_traveller_may_name_themselves_as_the_traveller(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInOnBehalfOf($traveller));

        $this->assertTrue(BusinessTrip::sole()->user->is($traveller));
    }

    public function test_secretariat_creates_a_trip_on_behalf_of_a_traveller(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        $traveller = User::factory()->employee()->create();

        $this->actingAs($secretariat)->post(route('trip.store'), TripForm::filledInOnBehalfOf($traveller));

        $this->assertTrue(BusinessTrip::sole()->user->is($traveller));
    }

    public function test_traveller_cannot_create_a_trip_on_behalf_of_somebody_else(): void
    {
        $traveller = User::factory()->employee()->create();
        $colleague = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)
            ->post(route('trip.store'), TripForm::filledInOnBehalfOf($colleague));

        $response->assertForbidden();
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_rejected_attempt_leaves_the_colleagues_profile_untouched(): void
    {
        $traveller = User::factory()->employee()->create();
        $colleague = User::factory()->employee()->create(['first_name' => 'Jana']);

        $response = $this->actingAs($traveller)->post(
            route('trip.store'),
            TripForm::filledInOnBehalfOf($colleague, ['first_name' => 'Overwritten'])
        );

        $response->assertForbidden();
        $this->assertSame('Jana', $colleague->fresh()->first_name);
    }

    public function test_malformed_traveller_reference_is_a_validation_error_not_a_crash(): void
    {
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)
            ->post(route('trip.store'), TripForm::filledInFor($traveller, ['target_user' => ['1', '2']]));

        $response->assertSessionHasErrors('target_user');
        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_another_iban_of_one_trip_leaves_the_profile_alone(): void
    {
        $traveller = User::factory()->employee()->create(['iban' => 'SK0000000000000000000000']);

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, ['iban' => 'SK3112000000198742637541']));

        $this->assertSame('SK3112000000198742637541', BusinessTrip::sole()->iban);
        $this->assertSame('SK0000000000000000000000', $traveller->fresh()->iban);
    }
}
