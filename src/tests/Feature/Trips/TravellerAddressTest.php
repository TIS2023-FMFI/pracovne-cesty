<?php

namespace Tests\Feature\Trips;

use App\Enums\Role;
use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/** Whether the address is required follows the traveller, not the person who sends the form (2B.2). */
class TravellerAddressTest extends DatabaseTestCase
{
    private const NO_ADDRESS = ['address' => null];

    public function test_the_secretariat_must_give_the_address_of_a_traveller_from_outside(): void
    {
        $student = User::factory()->student()->create(self::NO_ADDRESS);

        $this->actingAs(User::factory()->secretariat()->create())
            ->post(route('trip.store'), TripForm::filledInOnBehalfOf($student, self::NO_ADDRESS))
            ->assertSessionHasErrors('address');

        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_an_employee_needs_no_address_even_when_a_student_plans_the_trip_for_them(): void
    {
        $employee = User::factory()->employee()->create(self::NO_ADDRESS);
        $sender = User::factory()->student()->withRole(Role::ADMIN)->create();

        $this->actingAs($sender)
            ->post(route('trip.store'), TripForm::filledInOnBehalfOf($employee, self::NO_ADDRESS))
            ->assertSessionHasNoErrors();

        $this->assertTrue(BusinessTrip::sole()->user->is($employee));
    }
}
