<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Amounts in euros are kept in one form, so the documents print them and write them out in words; expenses
 * in euros are checked, amounts in a foreign currency stay free text (Peter, 13. 12.).
 */
class EuroAmountsTest extends DatabaseTestCase
{
    private const HINT = 'Zadajte sumu v eurách číslom, napr. 150 alebo 150,50.';

    public function test_the_conference_fee_is_kept_in_one_form(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), $this->withConferenceFee($traveller, '1 250,- €'))
            ->assertSessionHasNoErrors();

        $this->assertSame('1250', BusinessTrip::sole()->conferenceFee->amount);
    }

    /** A conference abroad may be paid in its own currency: such a fee stays as typed. */
    public function test_a_conference_fee_in_another_currency_stays_as_typed(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), $this->withConferenceFee($traveller, 'USD 400'))
            ->assertSessionHasNoErrors();

        $this->assertSame('USD 400', BusinessTrip::sole()->conferenceFee->amount);
    }

    public function test_an_expense_in_euros_is_kept_in_one_form(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::reportFor($trip, ['travelling_expense_eur' => '45.9 €']))
            ->assertSessionHasNoErrors();

        $this->assertSame('45,90', $trip->fresh()->travellingExpense->amount_eur);
    }

    public function test_an_expense_that_is_not_an_amount_is_refused(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::reportFor($trip, ['accommodation_expense_eur' => 'abc']))
            ->assertSessionHasErrors(['accommodation_expense_eur' => self::HINT]);
    }

    /** An amount typed before the check must not block an unrelated correction of the trip. */
    public function test_an_expense_saved_before_the_check_does_not_block_saving(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));
        $trip->fresh()->accommodationExpense->update(['amount_eur' => 'cca 150']);
        $trip->fresh()->update(['state' => TripState::CONFIRMED]);

        $this->put(route('trip.update', $trip), TripForm::reportFor($trip, ['accommodation_expense_eur' => 'cca 150']))
            ->assertSessionHasNoErrors();

        $this->assertSame('cca 150', $trip->fresh()->accommodationExpense->amount_eur);
    }

    public function test_an_amount_in_a_foreign_currency_stays_as_typed(): void
    {
        $trip = BusinessTrip::factory()->foreign()->confirmed()->create();

        $this->actingAs($trip->user)
            ->put(route('trip.update', $trip), TripForm::reportFor($trip, ['travelling_expense_foreign' => '200 USD']))
            ->assertSessionHasNoErrors();

        $this->assertSame('200 USD', $trip->fresh()->travellingExpense->amount_foreign);
    }

    private function withConferenceFee(User $traveller, string $amount): array
    {
        return TripForm::filledInFor($traveller, [
            'conference_fee' => 'conference_fee',
            'organiser_name' => 'Konferencia s.r.o.',
            'organiser_address' => 'Hlavná 1, Košice',
            'organiser_iban' => 'SK3112000000198742637541',
            'amount' => $amount,
        ]);
    }
}
