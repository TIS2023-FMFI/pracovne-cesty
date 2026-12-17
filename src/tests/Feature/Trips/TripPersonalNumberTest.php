<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use App\Support\DocumentSettings;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * "Osobné číslo" of the trip form (1.6.7): filled in by the system, overridden by the secretariat for one trip
 * only. The number linking the account with Pritomnost (users.personal_id) never changes through the form (B2).
 */
class TripPersonalNumberTest extends DatabaseTestCase
{
    private const LINK = '12345';

    private const TYPED = '999';

    private User $traveller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->traveller = User::factory()->employee()->create(['personal_id' => self::LINK]);
    }

    public function test_the_new_trip_form_shows_the_usual_number(): void
    {
        $student = User::factory()->student()->create(['personal_id' => null]);

        $this->actingAs($student)->get(route('trip.create'))->assertSee('value="10790002"', false);
    }

    public function test_the_secretariat_sees_the_number_of_the_person_the_trip_is_for(): void
    {
        $extern = User::factory()->extern()->create(['personal_id' => null]);

        $this->actingAs(User::factory()->secretariat()->create())->get(route('trip.create', ['user' => $extern->id]))
            ->assertSee('value="10790004"', false);
    }

    public function test_the_trip_page_shows_the_number_changed_in_the_settings(): void
    {
        DocumentSettings::store(['personal_number_extern' => '10999999']);
        $extern = User::factory()->extern()->create(['personal_id' => null]);
        $trip = BusinessTrip::factory()->for($extern)->create();

        $this->actingAs($extern)->get(route('trip.edit', $trip))->assertSee('value="10999999"', false);
    }

    public function test_a_traveller_creating_a_trip_cannot_set_the_number(): void
    {
        $this->actingAs($this->traveller)->post(route('trip.store'), TripForm::filledInFor($this->traveller, [
            'personal_number' => self::TYPED, 'personal_id' => self::TYPED,
        ]));

        $this->assertNull(BusinessTrip::sole()->personal_number);
        $this->assertSame(self::LINK, $this->traveller->fresh()->personal_id);
    }

    public function test_a_traveller_updating_a_trip_cannot_set_the_number(): void
    {
        $trip = $this->trip();

        $this->update($this->traveller, $trip, [
            'personal_number' => self::TYPED, 'personal_id' => self::TYPED, 'first_name' => 'Renamed',
        ])->assertSessionHasNoErrors();

        $this->assertNull($trip->fresh()->personal_number);
        $this->assertSame(self::LINK, $this->traveller->fresh()->personal_id);
        $this->assertNotSame('Renamed', $this->traveller->fresh()->first_name);
    }

    public function test_the_secretariat_overrides_the_number_for_this_trip_only(): void
    {
        $trip = $this->trip();
        $another = $this->trip();

        $this->updateAsSecretariat($trip, ['personal_number' => self::TYPED, 'personal_id' => self::TYPED])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::TYPED, $trip->fresh()->personal_number);
        $this->assertNull($another->fresh()->personal_number);
        $this->assertSame(self::LINK, $this->traveller->fresh()->personal_id);
        $this->actingAs($this->traveller)->get(route('trip.edit', $trip))
            ->assertSee('value="'.self::TYPED.'"', false);
    }

    public function test_the_usual_number_is_not_kept_with_the_trip(): void
    {
        $trip = $this->trip();

        $this->updateAsSecretariat($trip, ['personal_number' => self::LINK])->assertSessionHasNoErrors();

        $this->assertNull($trip->fresh()->personal_number);
    }

    public function test_emptying_the_number_returns_to_the_usual_one(): void
    {
        $trip = $this->trip(['personal_number' => self::TYPED]);

        $this->updateAsSecretariat($trip, ['personal_number' => ''])->assertSessionHasNoErrors();

        $this->assertNull($trip->fresh()->personal_number);
    }

    public function test_a_form_without_the_number_keeps_it(): void
    {
        $trip = $this->trip(['personal_number' => self::TYPED]);

        $this->updateAsSecretariat($trip, [])->assertSessionHasNoErrors();

        $this->assertSame(self::TYPED, $trip->fresh()->personal_number);
    }

    public function test_a_number_too_long_is_refused(): void
    {
        $this->updateAsSecretariat($this->trip(), ['personal_number' => '12345678901'])
            ->assertSessionHasErrors('personal_number');
    }

    private function trip(array $attributes = []): BusinessTrip
    {
        return BusinessTrip::factory()->for($this->traveller)->create($attributes);
    }

    private function updateAsSecretariat(BusinessTrip $trip, array $overrides): TestResponse
    {
        return $this->update(User::factory()->secretariat()->create(), $trip, $overrides);
    }

    private function update(User $user, BusinessTrip $trip, array $overrides): TestResponse
    {
        return $this->actingAs($user)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($this->traveller, $overrides + ['country_id' => $trip->country_id])
        );
    }
}
