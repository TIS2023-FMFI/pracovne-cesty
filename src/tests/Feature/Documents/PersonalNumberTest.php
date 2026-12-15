<?php

namespace Tests\Feature\Documents;

use App\Documents\PersonalNumber;
use App\Documents\TripFormContent;
use App\Models\BusinessTrip;
use App\Models\User;
use App\Support\DocumentSettings;
use Tests\DatabaseTestCase;

/** Which personal number belongs to whom (1.6.7, Peter 25. 11.). */
class PersonalNumberTest extends DatabaseTestCase
{
    public function test_employees_and_the_secretariat_have_their_own_number(): void
    {
        $this->assertUsual('10701234', User::factory()->employee()->create(['personal_id' => '10701234']));
        $this->assertUsual('10701235', User::factory()->secretariat()->create(['personal_id' => '10701235']));
    }

    public function test_students_and_doctoral_students_share_one_number(): void
    {
        $this->assertUsual('10790002', User::factory()->student()->create(['personal_id' => null]));
        $this->assertUsual('10790002', User::factory()->phdStudent()->create(['personal_id' => '10790041']));
    }

    public function test_external_people_share_another_number(): void
    {
        $this->assertUsual('10790004', User::factory()->extern()->create(['personal_id' => null]));
    }

    public function test_shared_numbers_come_from_the_settings(): void
    {
        DocumentSettings::store(['personal_number_student' => '111', 'personal_number_extern' => '222']);

        $this->assertUsual('111', User::factory()->phdStudent()->create());
        $this->assertUsual('222', User::factory()->extern()->create());
    }

    public function test_the_trip_form_document_prints_the_usual_number(): void
    {
        $trip = BusinessTrip::factory()->for(User::factory()->phdStudent()->create(['personal_id' => '10790041']))->create();

        $this->assertSame('10790002', $this->printedOn($trip));
    }

    public function test_the_trip_form_document_prints_the_number_typed_for_the_trip(): void
    {
        $trip = BusinessTrip::factory()->create(['personal_number' => '999']);

        $this->assertSame('999', $this->printedOn($trip));
    }

    private function assertUsual(string $expected, User $traveller): void
    {
        $this->assertSame($expected, PersonalNumber::usualFor($traveller, DocumentSettings::current()));
    }

    private function printedOn(BusinessTrip $trip): string
    {
        return TripFormContent::of($trip, DocumentSettings::current())->sections()['Cestujúci']['Osobné číslo'];
    }
}
