<?php

namespace Tests\Feature\Trips;

use App\Enums\DocumentType;
use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * #204: the meals not claimed always cover exactly the days of the trip, even after its dates change.
 */
class MealDeductionsOfTripsTest extends DatabaseTestCase
{
    public function test_moving_the_return_in_the_report_extends_the_meals_to_the_new_days(): void
    {
        $trip = BusinessTrip::factory()->confirmed()
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-12 18:00'))->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, [
            'datetime_end' => '2026-03-14T18:00', 'b0' => 'on',
        ]));

        $trip->refresh();
        $this->assertSame(TripState::COMPLETED, $trip->state);
        $this->assertSame('100'.str_repeat('000', 4), $trip->not_reimbursed_meals);
    }

    public function test_shortening_the_trip_in_the_report_drops_the_days_that_fell_out(): void
    {
        $trip = BusinessTrip::factory()->confirmed()
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-14 18:00'))->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip, [
            'datetime_end' => '2026-03-11T18:00', 'd1' => 'on', 'd4' => 'on',
        ]));

        $this->assertSame('000001', $trip->fresh()->not_reimbursed_meals);
    }

    public function test_the_secretariat_moving_the_dates_keeps_the_meals_in_step(): void
    {
        $trip = BusinessTrip::factory()->completed()
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-12 18:00'))->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id,
            'datetime_start' => '2026-03-10T08:00',
            'datetime_end' => '2026-03-13T18:00',
            'conclusion' => 'Správa.',
            'sofia_id' => $trip->sofia_id,
            'expense_estimation' => '',
        ]));

        $response->assertSessionHasNoErrors();
        $this->assertSame(4 * 3, strlen($trip->fresh()->not_reimbursed_meals));
    }

    public function test_opening_or_printing_a_trip_leaves_its_stored_meals_as_they_are(): void
    {
        $trip = BusinessTrip::factory()->closed()
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-12 18:00'))->create();
        $trip->forceFill(['not_reimbursed_meals' => '010'])->save();

        $this->actingAs($trip->user)->get(route('trip.edit', $trip))->assertOk();
        $printed = $this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => DocumentType::DOMESTIC_REPORT->value]));
        if ($printed->baseResponse instanceof BinaryFileResponse) {
            File::delete($printed->baseResponse->getFile()->getPathname());
        }

        $this->assertSame('010', $trip->fresh()->not_reimbursed_meals);
        $this->assertSame('010000000', $trip->fresh()->mealDeductions()->toFlags());
    }
}
