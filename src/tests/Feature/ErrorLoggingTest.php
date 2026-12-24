<?php

namespace Tests\Feature;

use App\Enums\PritomnostAbsenceConfirmedStatus;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Services\PritomnostGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * A failure the user only sees as a generic message must still reach the log, with its stack trace.
 */
class ErrorLoggingTest extends DatabaseTestCase
{
    public function test_failure_to_create_a_trip_is_logged_with_the_target_user(): void
    {
        Log::spy();
        $traveller = User::factory()->employee()->create();
        BusinessTrip::creating(fn () => throw new RuntimeException('boom'));

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $response->assertRedirect(route('homepage'));
        $this->assertSame(0, BusinessTrip::count());
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context = []) => ($context['exception'] ?? null) instanceof RuntimeException
                && ($context['user_id'] ?? null) === $traveller->id
        )->once();
    }

    public function test_failure_of_a_travellers_edit_is_logged_with_the_trip(): void
    {
        Log::spy();
        $trip = BusinessTrip::factory()->create();
        BusinessTrip::updating(fn () => throw new RuntimeException('boom'));

        $response = $this->actingAs($trip->user)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, ['country_id' => $trip->country_id])
        );

        $response->assertRedirect(route('trip.edit', $trip));
        $response->assertSessionHas('message');
        $this->assertTripFailureLogged($trip);
    }

    public function test_failure_of_a_secretariat_edit_is_logged_with_the_trip(): void
    {
        Log::spy();
        $secretariat = User::factory()->secretariat()->create();
        $trip = BusinessTrip::factory()->create();
        BusinessTrip::updating(fn () => throw new RuntimeException('boom'));

        $response = $this->actingAs($secretariat)->put(
            route('trip.update', $trip),
            TripForm::filledInFor($trip->user, ['country_id' => $trip->country_id])
        );

        $response->assertRedirect(route('trip.edit', $trip));
        $response->assertSessionHas('message');
        $this->assertTripFailureLogged($trip);
    }

    public function test_failure_to_write_the_absence_to_pritomnost_is_logged_with_the_trip(): void
    {
        Log::spy();
        $trip = BusinessTrip::factory()->create();
        PritomnostUser::factory()->matching($trip->user)->create();
        PritomnostAbsence::creating(fn () => throw new RuntimeException('boom'));

        $synchronized = app(PritomnostGateway::class)->recordTripAbsences($trip, PritomnostAbsenceConfirmedStatus::UNCONFIRMED);

        $this->assertTrue($synchronized->failed());
        $this->assertTripFailureLogged($trip);
    }

    public function test_failure_to_remove_the_absence_from_pritomnost_is_logged_with_the_trip(): void
    {
        Log::spy();
        $trip = BusinessTrip::factory()->create();
        PritomnostUser::factory()->matching($trip->user)->create();
        DB::connection('dochadzka')->beforeExecuting(function (string $query) {
            if (str_starts_with($query, 'delete from `absence`')) {
                throw new RuntimeException('boom');
            }
        });

        $removed = app(PritomnostGateway::class)->removeTripAbsences($trip);

        $this->assertTrue($removed->failed());
        $this->assertTripFailureLogged($trip);
    }

    private function assertTripFailureLogged(BusinessTrip $trip): void
    {
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context = []) => ($context['exception'] ?? null) instanceof RuntimeException
                && ($context['trip_id'] ?? null) === $trip->id
        )->once();
    }
}
