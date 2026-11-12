<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

class PersonalIdProtectionTest extends DatabaseTestCase
{
    private const ORIGINAL_PERSONAL_ID = '12345';

    private const POSTED_PERSONAL_ID = '999';

    public function test_traveller_creating_a_trip_cannot_change_their_personal_id(): void
    {
        $traveller = $this->travellerWithPersonalId();

        $this->actingAs($traveller)->post(
            route('trip.store'),
            TripForm::filledInFor($traveller, ['personal_id' => self::POSTED_PERSONAL_ID])
        );

        $this->assertSame(1, BusinessTrip::count());
        $this->assertSame(self::ORIGINAL_PERSONAL_ID, $traveller->fresh()->personal_id);
    }

    public function test_traveller_updating_their_trip_cannot_change_their_personal_id(): void
    {
        $traveller = $this->travellerWithPersonalId();
        $trip = BusinessTrip::factory()->for($traveller)->create();

        $this->actingAs($traveller)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($traveller, [
                'personal_id' => self::POSTED_PERSONAL_ID,
                'first_name' => 'Renamed',
                'country_id' => $trip->country_id,
            ])
        );

        $traveller->refresh();
        $this->assertSame(self::ORIGINAL_PERSONAL_ID, $traveller->personal_id);
        $this->assertSame('Renamed', $traveller->first_name);
    }

    public function test_secretariat_changes_the_personal_id_of_a_traveller(): void
    {
        $secretariat = User::factory()->admin()->create();
        $traveller = $this->travellerWithPersonalId();
        $trip = BusinessTrip::factory()->for($traveller)->create();

        $this->actingAs($secretariat)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($traveller, [
                'personal_id' => self::POSTED_PERSONAL_ID,
                'country_id' => $trip->country_id,
            ])
        );

        $this->assertSame(self::POSTED_PERSONAL_ID, $traveller->fresh()->personal_id);
    }

    public function test_secretariat_must_supply_a_personal_id(): void
    {
        $secretariat = User::factory()->admin()->create();
        $traveller = $this->travellerWithPersonalId();
        $trip = BusinessTrip::factory()->for($traveller)->create();

        $response = $this->actingAs($secretariat)->put(
            route('trip.update', $trip),
            $this->withoutPersonalId(TripForm::filledInFor($traveller, ['country_id' => $trip->country_id]))
        );

        $response->assertSessionHasErrors('personal_id');
    }

    private function withoutPersonalId(array $form): array
    {
        unset($form['personal_id']);

        return $form;
    }

    private function travellerWithPersonalId(): User
    {
        return User::factory()->employee()->create(['personal_id' => self::ORIGINAL_PERSONAL_ID]);
    }
}
