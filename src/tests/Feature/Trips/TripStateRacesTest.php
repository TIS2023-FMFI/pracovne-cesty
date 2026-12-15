<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Exceptions\TripStateNotAllowed;
use App\Models\BusinessTrip;
use App\Models\User;
use App\Services\TripSubmission;
use App\Services\TripWorkflow;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Two people act on one trip at once: the second action was decided on a state the trip no longer has. It is
 * refused, instead of overwriting what the first one did.
 */
class TripStateRacesTest extends DatabaseTestCase
{
    /** @return array<string, array{TripState, TripState, Closure(TripWorkflow, BusinessTrip): mixed}> */
    public static function actionsOvertaken(): array
    {
        return [
            'confirmed after it was cancelled' => [TripState::NEW, TripState::CANCELLED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->confirm($trip, '2026-0042')],
            'cancelled after it was confirmed' => [TripState::NEW, TripState::CONFIRMED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->cancel($trip, 'Zrušené.')],
            'cancellation asked after the report' => [TripState::CONFIRMED, TripState::COMPLETED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->requestCancellation($trip, 'Zrušené.')],
            'closed twice' => [TripState::COMPLETED, TripState::CLOSED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->close($trip)],
            'edited after it was confirmed' => [TripState::NEW, TripState::CONFIRMED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->edit($trip, self::changedPlace())],
            'reported after it was cancelled' => [TripState::CONFIRMED, TripState::CANCELLED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->fileReport($trip, self::changedPlace())],
            'corrected after it was cancelled' => [TripState::CONFIRMED, TripState::CANCELLED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->correct($trip, self::changedPlace(), User::factory()->admin()->create())],
        ];
    }

    #[DataProvider('actionsOvertaken')]
    public function test_an_action_on_a_state_the_trip_no_longer_has_is_refused(TripState $seen, TripState $actual, Closure $action): void
    {
        Mail::fake();
        $trip = BusinessTrip::factory()->inState($seen)->create();
        BusinessTrip::whereKey($trip->id)->update(['state' => $actual]);
        $stored = DB::table('business_trips')->find($trip->id);

        try {
            $action(app(TripWorkflow::class), $trip);
            $this->fail('The overtaken action was carried out.');
        } catch (TripStateNotAllowed $refusal) {
            $this->assertSame('Stav cesty sa medzitým zmenil. Skontrolujte ju a akciu zopakujte, ak je stále potrebná.', $refusal->getMessage());
        }

        $this->assertEquals($stored, DB::table('business_trips')->find($trip->id));
        Mail::assertNothingSent();
    }

    public function test_the_state_is_read_under_a_lock_so_that_the_second_action_waits_for_the_first(): void
    {
        Mail::fake();
        $trip = BusinessTrip::factory()->create();
        $queries = [];
        Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->sql;
        });

        app(TripWorkflow::class)->confirm($trip, '2026-0042');

        $aboutTrip = array_values(array_filter($queries, static fn (string $sql) => str_contains($sql, '`business_trips`')));
        $this->assertStringEndsWith('for update', $aboutTrip[0]);
        $this->assertStringStartsWith('update `business_trips`', $aboutTrip[1]);
    }

    private static function changedPlace(): TripSubmission
    {
        return new TripSubmission(tripData: ['place' => 'Zmenené miesto'], expenses: []);
    }
}
