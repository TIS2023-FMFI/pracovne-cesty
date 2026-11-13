<?php

namespace Tests\Feature\Trips;

use App\Enums\PritomnostAbsenceType;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * What a trip writes into the attendance system (Pritomnost) and when.
 */
class TripPritomnostSyncTest extends DatabaseTestCase
{
    private const IDENTIFIER = '2026-0042';

    /** Personal number of the person who approves absences in Pritomnost (PritomnostUser::REQUEST_VALIDATOR_ID). */
    private const ABSENCE_APPROVER_PERSONAL_ID = '822';

    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->secretariat = User::factory()->admin()->create();
    }

    public function test_confirming_a_trip_writes_one_unconfirmed_absence_per_day(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:30', '2026-03-12 17:45');

        $this->confirm($trip);

        $absences = PritomnostAbsence::where('user_id', $pritomnostUser->id)->orderBy('date_time')->get();
        $this->assertSame(
            ['2026-03-10', '2026-03-11', '2026-03-12'],
            $absences->map(fn (PritomnostAbsence $absence) => $absence->date_time->format('Y-m-d'))->all()
        );
        $this->assertSame(['08:30:00', '00:00:00', '00:00:00'], $absences->pluck('from_time')->all());
        $this->assertSame(['23:59:59', '23:59:59', '17:45:00'], $absences->pluck('to_time')->all());
        $absences->each(function (PritomnostAbsence $absence) use ($trip) {
            $this->assertSame(PritomnostAbsenceType::BUSINESS_TRIP, $absence->type);
            $this->assertFalse($absence->confirmation);
            $this->assertSame($trip->id, $absence->cesty_id);
            $this->assertStringContainsString($trip->place, $absence->description);
        });
    }

    public function test_confirming_replaces_a_vacation_but_leaves_other_absences_of_that_day(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $this->absenceOf($pritomnostUser, '2026-03-10', PritomnostAbsenceType::VACATION);
        $this->absenceOf($pritomnostUser, '2026-03-11', PritomnostAbsenceType::SICK);

        $this->confirm($trip);

        $this->assertSame(
            ['2026-03-10' => PritomnostAbsenceType::BUSINESS_TRIP, '2026-03-11' => PritomnostAbsenceType::SICK],
            PritomnostAbsence::where('user_id', $pritomnostUser->id)->orderBy('date_time')->get()
                ->mapWithKeys(fn (PritomnostAbsence $absence) => [$absence->date_time->format('Y-m-d') => $absence->type])
                ->all()
        );
    }

    public function test_confirming_asks_the_absence_approver_in_pritomnost_for_approval(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $approver = PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER_PERSONAL_ID]);

        $this->confirm($trip);

        Mail::assertSent(
            SimpleMail::class,
            fn (SimpleMail $mail) => $mail->hasTo($approver->email)
                && $mail->viewTemplate === 'emails.synced_trip_request_admin'
        );
    }

    public function test_trip_of_somebody_unknown_to_pritomnost_writes_nothing_there(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->confirm($trip)->assertSessionHas('message');

        $this->assertSame(0, PritomnostAbsence::count());
    }

    public function test_cancelling_removes_the_absences_of_that_trip_only(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $this->confirm($trip);
        $unrelated = $this->absenceOf($pritomnostUser, '2026-04-01', PritomnostAbsenceType::VACATION);

        $this->actingAs($this->secretariat)->put(route('trip.cancel', $trip));

        $this->assertSame([$unrelated->id], PritomnostAbsence::pluck('id')->all());
    }

    public function test_changing_the_dates_moves_the_absences(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $this->confirm($trip);

        $this->actingAs($trip->user)->put(route('trip.update', $trip->fresh()), TripForm::reportFor($trip, [
            'datetime_start' => '2026-03-11T09:00',
            'datetime_end' => '2026-03-13T16:00',
        ]));

        $this->assertSame(
            ['2026-03-11', '2026-03-12', '2026-03-13'],
            PritomnostAbsence::where('user_id', $pritomnostUser->id)->orderBy('date_time')->get()
                ->map(fn (PritomnostAbsence $absence) => $absence->date_time->format('Y-m-d'))->all()
        );
    }

    public function test_an_edit_that_keeps_the_dates_leaves_the_absences_alone(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $this->confirm($trip);
        $absenceIdsBefore = PritomnostAbsence::orderBy('id')->pluck('id')->all();

        $this->actingAs($trip->user)->put(route('trip.update', $trip->fresh()), TripForm::reportFor($trip->fresh()));

        $this->assertSame($absenceIdsBefore, PritomnostAbsence::orderBy('id')->pluck('id')->all());
    }

    /** @return array{BusinessTrip, PritomnostUser} */
    private function tripOfSomebodyKnownToPritomnost(string $start, string $end): array
    {
        $traveller = User::factory()->employee()->create();
        $pritomnostUser = PritomnostUser::factory()->matching($traveller)->create();
        $trip = BusinessTrip::factory()->for($traveller)->between(Carbon::parse($start), Carbon::parse($end))->create();

        return [$trip, $pritomnostUser];
    }

    private function confirm(BusinessTrip $trip)
    {
        return $this->actingAs($this->secretariat)->put(route('trip.confirm', $trip), ['sofia_id' => self::IDENTIFIER]);
    }

    private function absenceOf(PritomnostUser $pritomnostUser, string $day, PritomnostAbsenceType $type): PritomnostAbsence
    {
        return PritomnostAbsence::create([
            'user_id' => $pritomnostUser->id,
            'date_time' => $day,
            'from_time' => '00:00:00',
            'to_time' => '23:59:59',
            'type' => $type,
            'description' => 'iná neprítomnosť',
        ]);
    }
}
