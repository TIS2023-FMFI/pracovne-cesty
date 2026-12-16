<?php

namespace Tests\Feature\Trips;

use App\Enums\PositionTitle;
use App\Enums\PritomnostAbsenceType;
use App\Enums\PritomnostUserStatus;
use App\Enums\TripState;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * What a trip writes into the attendance system (Pritomnost) and when.
 */
class TripPritomnostSyncTest extends DatabaseTestCase
{
    private const IDENTIFIER = '2026-0042';

    /** Personal number of the person who approves absences in Pritomnost, as set on the production server. */
    private const ABSENCE_APPROVER_PERSONAL_ID = '10700490';

    private const APPROVAL_REQUEST_TEMPLATE = 'emails.synced_trip_request_admin';

    private const DAYS_TAKEN = 'Cestujúci už má v Dochádzke na niektoré dni inú neprítomnosť, cesta sa na ne nezapísala: ';

    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->secretariat = User::factory()->secretariat()->create();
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

    public function test_confirming_names_the_days_another_absence_already_takes(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-13 18:00');
        $this->absenceOf($pritomnostUser, '2026-03-10', PritomnostAbsenceType::VACATION);
        $this->absenceOf($pritomnostUser, '2026-03-11', PritomnostAbsenceType::SICK);
        $this->absenceOf($pritomnostUser, '2026-03-13', PritomnostAbsenceType::HOME_OFFICE);

        $response = $this->confirm($trip);

        $response->assertSessionHas('message', 'Cesta bola potvrdená, identifikátor zo systému SOFIA bol priradený.')
            ->assertSessionHas('warning', self::DAYS_TAKEN.'11. 3. 2026, 13. 3. 2026.');
    }

    public function test_confirming_a_trip_with_every_day_free_warns_of_nothing(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');

        $this->confirm($trip)->assertSessionMissing('warning');
    }

    public function test_the_note_on_the_linked_account_and_the_taken_days_are_both_told(): void
    {
        $trip = BusinessTrip::factory()->for(User::factory()->extern()->create(['personal_id' => '4712']))
            ->between(Carbon::parse('2026-03-10 08:00'), Carbon::parse('2026-03-11 18:00'))->create();
        $pritomnostUser = PritomnostUser::factory()->create(['personal_id' => '4712', 'status' => PritomnostUserStatus::DISABLED]);
        $this->absenceOf($pritomnostUser, '2026-03-11', PritomnostAbsenceType::SICK);

        $response = $this->actingAs($this->secretariat)
            ->put(route('trip.confirm', $trip), ['sofia_id' => self::IDENTIFIER]);

        $response->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'je v Prítomnosti vypnutý')
            && str_contains($warning, "\n".self::DAYS_TAKEN.'11. 3. 2026.'));
    }

    public function test_nobody_is_asked_to_approve_absences_when_every_day_was_taken(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-10 18:00');
        $this->absenceOf($pritomnostUser, '2026-03-10', PritomnostAbsenceType::SICK);
        PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER_PERSONAL_ID]);

        $this->confirm($trip);

        Mail::assertNotSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->viewTemplate === self::APPROVAL_REQUEST_TEMPLATE);
    }

    public function test_changing_the_dates_names_the_days_another_absence_already_takes(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $this->confirm($trip);
        $this->absenceOf($pritomnostUser, '2026-03-12', PritomnostAbsenceType::SICK);

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip->fresh()), TripForm::reportFor($trip, [
            'datetime_end' => '2026-03-12T16:00',
        ]));

        $response->assertSessionHas('message', 'Údaje o ceste boli úspešne aktualizované.')
            ->assertSessionHas('warning', self::DAYS_TAKEN.'12. 3. 2026.');
    }

    public function test_absences_written_when_the_planned_trip_was_re_dated_are_the_trips_own(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $approver = PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER_PERSONAL_ID]);
        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::filledInFor($trip->user, [
            'country_id' => $trip->country_id,
            'datetime_start' => '2026-03-11T09:00',
            'datetime_end' => '2026-03-12T16:00',
        ]));
        $this->assertSame(2, PritomnostAbsence::where('cesty_id', $trip->id)->count());

        $response = $this->confirm($trip->fresh());

        $response->assertSessionMissing('warning');
        $this->assertSame(2, PritomnostAbsence::where('cesty_id', $trip->id)->count());
        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($approver->email));
    }

    public function test_confirming_asks_the_absence_approver_in_pritomnost_for_approval(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $approver = PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER_PERSONAL_ID]);

        $this->confirm($trip);

        Mail::assertSent(
            SimpleMail::class,
            fn (SimpleMail $mail) => $mail->hasTo($approver->email)
                && $mail->viewTemplate === self::APPROVAL_REQUEST_TEMPLATE
        );
    }

    public function test_the_absence_approver_is_the_department_chair_in_the_document_settings(): void
    {
        Staff::where('position', PositionTitle::DAI_CHAIR)->update(['personal_id' => '4711']);
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $newChair = PritomnostUser::factory()->create(['personal_id' => '4711']);
        $formerChair = PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER_PERSONAL_ID]);

        $this->confirm($trip);

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($newChair->email));
        Mail::assertNotSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($formerChair->email));
    }

    public function test_trip_of_somebody_unknown_to_pritomnost_writes_nothing_there(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->confirm($trip);

        $this->assertSame(TripState::CONFIRMED, $trip->fresh()->state);
        $this->assertSame(0, PritomnostAbsence::count());
        Mail::assertNotSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->viewTemplate === self::APPROVAL_REQUEST_TEMPLATE);
    }

    public function test_cancelling_removes_the_absences_of_that_trip_only(): void
    {
        [$trip, $pritomnostUser] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $otherTrip = BusinessTrip::factory()->for($trip->user)
            ->between(Carbon::parse('2026-05-04 08:00'), Carbon::parse('2026-05-05 18:00'))->create();
        $this->confirm($trip);
        $this->confirm($otherTrip, '2026-0043');
        $unrelated = $this->absenceOf($pritomnostUser, '2026-04-01', PritomnostAbsenceType::VACATION);
        $this->assertSame(2, PritomnostAbsence::where('cesty_id', $trip->id)->count());

        $this->actingAs($this->secretariat)->put(route('trip.cancel', $trip));

        $this->assertSame(0, PritomnostAbsence::where('cesty_id', $trip->id)->count());
        $this->assertSame(2, PritomnostAbsence::where('cesty_id', $otherTrip->id)->count());
        $this->assertNotNull($unrelated->fresh());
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

    public function test_re_dating_keeps_an_absence_already_approved_in_pritomnost_approved(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $this->confirm($trip);
        PritomnostAbsence::where('cesty_id', $trip->id)->update(['confirmation' => true]);

        $this->actingAs($trip->user)->put(route('trip.update', $trip->fresh()), TripForm::reportFor($trip, [
            'datetime_end' => '2026-03-12T16:00',
        ]));

        $absences = PritomnostAbsence::where('cesty_id', $trip->id)->get();
        $this->assertCount(3, $absences);
        $this->assertTrue($absences->every(fn (PritomnostAbsence $absence) => $absence->confirmation));
    }

    public function test_a_one_day_trip_writes_one_absence_from_start_to_end(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 07:15', '2026-03-10 19:40');

        $this->confirm($trip);

        $absence = PritomnostAbsence::where('cesty_id', $trip->id)->sole();
        $this->assertSame(['07:15:00', '19:40:00'], [$absence->from_time, $absence->to_time]);
    }

    public function test_an_edit_that_keeps_the_dates_leaves_the_absences_alone(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-10 08:00', '2026-03-11 18:00');
        $this->confirm($trip);
        $absenceIdsBefore = PritomnostAbsence::orderBy('id')->pluck('id')->all();
        $this->assertNotEmpty($absenceIdsBefore);

        $response = $this->actingAs($trip->user)->put(route('trip.update', $trip->fresh()), TripForm::reportFor($trip->fresh()));

        $response->assertRedirect(route('trip.edit', $trip));
        $this->assertSame(TripState::COMPLETED, $trip->fresh()->state);
        $this->assertSame($absenceIdsBefore, PritomnostAbsence::orderBy('id')->pluck('id')->all());
    }

    public function test_the_approval_request_gives_the_date_the_slovak_way(): void
    {
        [$trip] = $this->tripOfSomebodyKnownToPritomnost('2026-03-05 08:00', '2026-03-06 18:00');
        $approver = PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER_PERSONAL_ID]);

        $this->confirm($trip);

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($approver->email)
            && str_contains($mail->messageText, 'Dátum: 5. 3. 2026')
            && str_contains($mail->subjectLine, '(5. 3. 2026)'));
    }

    /** @return array{BusinessTrip, PritomnostUser} */
    private function tripOfSomebodyKnownToPritomnost(string $start, string $end): array
    {
        $traveller = User::factory()->employee()->create();
        $pritomnostUser = PritomnostUser::factory()->matching($traveller)->create();
        $trip = BusinessTrip::factory()->for($traveller)->between(Carbon::parse($start), Carbon::parse($end))->create();

        return [$trip, $pritomnostUser];
    }

    private function confirm(BusinessTrip $trip, string $identifier = self::IDENTIFIER): TestResponse
    {
        return $this->actingAs($this->secretariat)->put(route('trip.confirm', $trip), ['sofia_id' => $identifier]);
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
