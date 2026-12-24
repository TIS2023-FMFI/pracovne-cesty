<?php

namespace Tests\Feature\Trips;

use App\Enums\TripState;
use App\Exceptions\TripStateNotAllowed;
use App\Models\BusinessTrip;
use App\Models\Country;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Services\TripSubmission;
use App\Services\TripWorkflow;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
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
            'confirmed with linking after it was cancelled' => [TripState::NEW, TripState::CANCELLED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->confirmLinkingAttendance($trip, '2026-0042', null)],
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
            'corrected with the report after it was cancelled' => [TripState::CONFIRMED, TripState::CANCELLED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->correctAndFileReport($trip, self::changedPlace(), User::factory()->secretariat()->create())],
            'corrected after it was cancelled' => [TripState::CONFIRMED, TripState::CANCELLED,
                static fn (TripWorkflow $workflow, BusinessTrip $trip) => $workflow->correct($trip, self::changedPlace(), User::factory()->secretariat()->create())],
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

    public function test_a_cancellation_uncounts_the_country_somebody_has_just_changed(): void
    {
        Mail::fake();
        [$trip, $first, $second] = $this->tripJustMovedToAnotherCountry();

        app(TripWorkflow::class)->cancel($trip, 'Zrušené.');

        $this->assertSame(5, $first->fresh()->trips_count);
        $this->assertSame(4, $second->fresh()->trips_count);
    }

    public function test_an_edit_returning_the_trip_to_the_country_it_was_read_with_is_saved_and_counted(): void
    {
        Mail::fake();
        [$trip, $first, $second] = $this->tripJustMovedToAnotherCountry();

        app(TripWorkflow::class)->edit($trip, new TripSubmission(tripData: ['country_id' => $first->id]));

        $this->assertSame($first->id, $trip->fresh()->country_id);
        $this->assertSame(6, $first->fresh()->trips_count);
        $this->assertSame(4, $second->fresh()->trips_count);
    }

    public function test_absences_follow_dates_somebody_has_just_changed(): void
    {
        Mail::fake();
        $trip = BusinessTrip::factory()->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-10 18:00'))->create();
        PritomnostUser::factory()->matching($trip->user)->create();
        $sameTripElsewhere = BusinessTrip::find($trip->id);
        $workflow = app(TripWorkflow::class);
        $workflow->edit($sameTripElsewhere, self::between('2026-03-17 08:00', '2026-03-17 18:00'));

        $workflow->edit($trip, self::between('2026-03-10 08:00', '2026-03-10 18:00'));

        $this->assertSame('2026-03-10', $trip->fresh()->datetime_start->format('Y-m-d'));
        $this->assertSame('2026-03-10', PritomnostAbsence::where('cesty_id', $trip->id)->sole()->date_time->format('Y-m-d'));
    }

    /** @return array{BusinessTrip, Country, Country} the trip as read before the move, the country it left and the new one */
    private function tripJustMovedToAnotherCountry(): array
    {
        $trip = BusinessTrip::factory()->create();
        $first = $trip->country;
        $second = Country::whereKeyNot($first->id)->firstOrFail();
        Country::whereKey([$first->id, $second->id])->update(['trips_count' => 5]);
        BusinessTrip::whereKey($trip->id)->update(['country_id' => $second->id]);

        return [$trip, $first, $second];
    }

    private static function between(string $start, string $end): TripSubmission
    {
        return new TripSubmission(tripData: ['datetime_start' => $start, 'datetime_end' => $end]);
    }

    private static function changedPlace(): TripSubmission
    {
        return new TripSubmission(tripData: ['place' => 'Zmenené miesto'], expenses: []);
    }
}
