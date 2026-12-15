<?php

namespace Tests\Feature\History;

use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\Country;
use App\Models\Expense;
use App\Models\User;
use App\ViewModels\TripHistory;
use Tests\DatabaseTestCase;

/** The history of a trip as the secretariat reads it on the trip page. */
class TripHistoryTest extends DatabaseTestCase
{
    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secretariat = User::factory()->secretariat()->create(['first_name' => 'Sára', 'last_name' => 'Vzorná']);
        $this->actingAs($this->secretariat);
    }

    public function test_values_are_told_in_words_newest_first(): void
    {
        $austria = Country::where('name', 'Rakúsko')->sole();
        $trip = BusinessTrip::factory()->create(['country_id' => Country::getIdOf('Slovensko')]);

        $trip->update(['country_id' => $austria->id]);
        $trip->update(['state' => TripState::CONFIRMED]);
        $trip->update(['datetime_start' => '2027-03-04 08:30']);
        $trip->update(['not_reimbursed_meals' => '101100']);

        $rows = TripHistory::of($trip);
        $this->assertSame('3', array_shift($rows)['to']);
        $this->assertSame(['Začiatok cesty', 'Stav', 'Štát', 'Cesta'], array_column($rows, 'what'));
        $this->assertStringContainsString('4. 3. 2027', $rows[0]['to']);
        $this->assertSame(['Nová', 'Potvrdená'], [$rows[1]['from'], $rows[1]['to']]);
        $this->assertSame(['Slovensko', 'Rakúsko', 'Sára Vzorná'], [$rows[2]['from'], $rows[2]['to'], $rows[2]['who']]);
    }

    public function test_the_expenses_and_the_removed_conference_fee_belong_to_the_trip(): void
    {
        $trip = BusinessTrip::factory()->create();
        $travelling = Expense::create(['amount_eur' => '100.00', 'reimburse' => true]);
        $fee = ConferenceFee::factory()->create(['organiser_name' => 'ACM']);
        $trip->update(['travelling_expense_id' => $travelling->id, 'conference_fee_id' => $fee->id]);

        $travelling->update(['amount_eur' => '120.00']);
        $trip->update(['conference_fee_id' => null]);
        $fee->delete();
        Expense::create(['amount_eur' => '999.00', 'reimburse' => true])->update(['amount_eur' => '998.00']);

        $rows = collect(TripHistory::of($trip->fresh()));
        $this->assertSame(['100.00', '120.00'], [$rows->firstWhere('what', 'Cestovné – Suma v EUR')['from'], $rows->firstWhere('what', 'Cestovné – Suma v EUR')['to']]);
        $this->assertSame(['ACM', '–'], [$rows->firstWhere('what', 'Konferenčný poplatok – Názov organizácie')['from'], $rows->firstWhere('what', 'Konferenčný poplatok – Názov organizácie')['to']]);
        $this->assertEmpty($rows->where('to', '998.00'), 'An expense of another trip.');
        $this->assertEmpty($rows->filter(fn (array $row) => str_contains($row['what'], '_')), 'A technical name leaked.');
    }

    public function test_only_who_processes_trips_sees_it(): void
    {
        $trip = BusinessTrip::factory()->create();
        $trip->update(['place' => 'Praha']);

        $this->actingAs(User::factory()->secretariat()->create())->get(route('trip.edit', $trip))
            ->assertSee('História zmien')
            ->assertSee('Sára Vzorná');
        foreach ([$trip->user, User::factory()->management()->create()] as $viewer) {
            $this->actingAs($viewer)->get(route('trip.edit', $trip))->assertOk()->assertDontSee('História zmien');
        }
    }
}
