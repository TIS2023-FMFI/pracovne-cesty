<?php

namespace Tests\Feature\Absences;

use App\Enums\Language;
use App\Enums\PositionTitle;
use App\Enums\PritomnostAbsenceConfirmedStatus;
use App\Enums\PritomnostUserStatus;
use App\Enums\TripState;
use App\Mail\SimpleMail;
use App\Models\AuditEntry;
use App\Models\BusinessTrip;
use App\Models\PritomnostAbsence;
use App\Models\PritomnostUser;
use App\Models\Staff;
use App\Models\User;
use App\Services\AbsenceApproval;
use App\Services\PritomnostGateway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;

/** The head of the department approves the absences of confirmed trips, reminded of them once a working day (2C, P9). */
class AbsenceApprovalTest extends DatabaseTestCase
{
    private User $approver;

    private PritomnostUser $approverInPritomnost;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo(Carbon::parse('2027-02-03 10:00'));
        $this->approver = User::factory()->employee()->create();
        $this->approverInPritomnost = PritomnostUser::factory()->matching($this->approver)->create(['password' => Hash::make('shared-secret')]);
        Staff::updateOrCreate(['position' => PositionTitle::DAI_CHAIR], ['personal_id' => $this->approver->personal_id]);
    }

    public function test_the_page_lists_the_trips_whose_absences_wait(): void
    {
        $waiting = $this->tripWithAbsences('2027-02-10');
        $approved = $this->tripWithAbsences('2027-02-11', confirmation: PritomnostAbsenceConfirmedStatus::CONFIRMED);
        $longAgo = $this->tripWithAbsences('2026-12-01');
        $cancelled = $this->tripWithAbsences('2027-02-12', TripState::CANCELLED);
        $notConfirmed = $this->tripWithAbsences('2027-02-12', TripState::NEW);
        $recent = $this->tripWithAbsences('2027-01-20', TripState::CLOSED);

        $trips = $this->actingAs($this->approver)->get(route('absences.index'))->assertOk()->viewData('trips');

        $this->assertSame([$recent->id, $waiting->id], $trips->modelKeys());
    }

    public function test_one_trip_or_all_of_them_are_approved_and_the_history_says_by_whom(): void
    {
        $trips = [$this->tripWithAbsences('2027-02-10'), $this->tripWithAbsences('2027-02-11'), $this->tripWithAbsences('2027-02-12')];
        $this->actingAs($this->approver);

        $this->put(route('absences.approve'), $this->seen($trips[0]))->assertRedirect(route('absences.index'))->assertSessionHas('message');
        $this->assertSame([2, 0, 0], array_map($this->approvedDays(...), $trips));

        $this->put(route('absences.approve'), $this->seen(...$trips));
        $this->assertSame([2, 2, 2], array_map($this->approvedDays(...), $trips));

        $entry = AuditEntry::whereMorphedTo('auditable', $trips[0])->where('column_name', 'absences_approved')->sole();
        $this->assertTrue($entry->user->is($this->approver));
        $this->actingAs(User::factory()->secretariat()->create())->get(route('trip.edit', $trips[0]))->assertSee('Neprítomnosť schválená');
    }

    public function test_the_approver_is_told_which_trips_changed_since_the_page_was_loaded(): void
    {
        $trips = [$this->tripWithAbsences('2027-02-10'), $this->tripWithAbsences('2027-03-01')];
        $seen = $this->seen(...$trips);
        $seen['trips'][$trips[1]->id] = '2027-03-01 08:00:00/2027-03-02 20:00:00';

        $this->actingAs($this->approver)->put(route('absences.approve'), $seen)
            ->assertSessionHas('message', 'Schválené cesty: 1 z 2. Ostatné sa medzitým zmenili alebo už nečakajú, pozrite si ich znova.');
    }

    public function test_only_what_waits_is_approved(): void
    {
        $cancelled = $this->tripWithAbsences('2027-02-12', TripState::CANCELLED);

        $this->actingAs($this->approver)->put(route('absences.approve'), ['trips' => $this->seen($cancelled)['trips'] + [999999 => 'x']])->assertRedirect(route('absences.index'));
        $this->put(route('absences.approve'), ['trips' => 'x'])->assertSessionHasErrors('trips');

        $this->assertSame(0, $this->approvedDays($cancelled));
    }

    public function test_nobody_else_approves(): void
    {
        $trip = $this->tripWithAbsences('2027-02-10');

        foreach ([User::factory()->secretariat()->create(), User::factory()->management()->create(), User::factory()->admin()->create(), $trip->user] as $person) {
            $this->actingAs($person)->get(route('absences.index'))->assertForbidden();
            $this->put(route('absences.approve'), $this->seen($trip))->assertForbidden();
        }
        // Without an approver set nobody is one, not even somebody without a number
        Staff::where('position', PositionTitle::DAI_CHAIR)->update(['personal_id' => null]);
        $this->actingAs(User::factory()->employee()->create(['personal_id' => null]))->get(route('absences.index'))->assertForbidden();

        $this->assertSame(0, $this->approvedDays($trip));
    }

    public function test_the_link_in_the_mail_leads_through_the_login_back_to_the_page(): void
    {
        $this->get(route('absences.index'))->assertRedirect();

        $this->post(route('user.login'), ['username' => $this->approverInPritomnost->username, 'password' => 'shared-secret', 'remember' => '1'])
            ->assertRedirect(route('absences.index'))
            ->assertCookie(auth()->guard()->getRecallerName());
    }

    public function test_a_device_is_remembered_only_when_asked(): void
    {
        $this->post(route('user.login'), ['username' => $this->approverInPritomnost->username, 'password' => 'shared-secret'])
            ->assertCookieMissing(auth()->guard()->getRecallerName());
    }

    public function test_who_is_disabled_in_pritomnost_is_logged_out(): void
    {
        $this->actingAs($this->approver)->get(route('absences.index'))->assertOk();
        $this->approverInPritomnost->forceFill(['status' => PritomnostUserStatus::DISABLED])->save();

        $this->actingAs($this->approver->fresh())->get(route('absences.index'))->assertRedirect(route('homepage'));
        $this->assertGuest();
    }

    public function test_one_mail_names_everything_that_waits(): void
    {
        $trips = [$this->tripWithAbsences('2027-02-10'), $this->tripWithAbsences('2027-03-01')];

        $this->artisan('absences:request-approval')->assertSuccessful();

        Mail::assertSent(SimpleMail::class, 1);
        Mail::assertSent(SimpleMail::class, function (SimpleMail $mail) use ($trips) {
            $mail->assertHasSubject('Neprítomnosti na schválenie (2)');
            foreach ([$trips[0]->user->fullName(), $trips[0]->place, '10. 2. 2027', $trips[1]->user->fullName(), route('absences.index')] as $text) {
                $mail->assertSeeInText($text);
            }
            $mail->assertSeeInHtml(route('absences.index'));

            return $mail->hasTo($this->approverInPritomnost->email);
        });
    }

    public function test_the_mail_is_in_the_language_the_approver_chose_here(): void
    {
        $this->approver->update(['language' => Language::ENGLISH]);
        $this->tripWithAbsences('2027-02-10');

        $this->artisan('absences:request-approval')->assertSuccessful();

        Mail::assertSent(SimpleMail::class, static function (SimpleMail $mail) {
            $mail->assertHasSubject('Absences to approve (1)');
            $mail->assertSeeInText('the absences of these business trips wait for approval:');

            return true;
        });
    }

    public function test_no_mail_is_sent_when_nothing_waits_or_nobody_approves(): void
    {
        $this->artisan('absences:request-approval')->assertSuccessful();

        $this->tripWithAbsences('2027-02-10');
        Staff::where('position', PositionTitle::DAI_CHAIR)->update(['personal_id' => null]);
        $this->artisan('absences:request-approval')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_only_the_approver_has_the_page_in_the_menu(): void
    {
        $this->actingAs($this->approver)->get(route('homepage'))->assertSee(route('absences.index'));
        $this->actingAs(User::factory()->secretariat()->create())->get(route('homepage'))->assertDontSee(route('absences.index'));
    }

    public function test_dates_changed_since_the_page_was_opened_are_not_approved(): void
    {
        $trip = $this->tripWithAbsences('2027-02-10');
        $seen = $this->seen($trip);
        $trip->update(['datetime_end' => Carbon::parse('2027-02-20 18:00')]);

        $this->actingAs($this->approver)->put(route('absences.approve'), $seen)->assertSessionHas('message', 'Tieto cesty už na schválenie nečakajú alebo sa medzitým zmenili.');

        $this->assertSame(0, $this->approvedDays($trip));
        $this->assertFalse(AuditEntry::where('column_name', 'absences_approved')->exists());
    }

    /** @return array{trips: array<int, string>} what the page sends for the trips */
    private function seen(BusinessTrip ...$trips): array
    {
        return ['trips' => collect($trips)->mapWithKeys(static fn (BusinessTrip $trip) => [$trip->id => AbsenceApproval::datesOf($trip->fresh())])->all()];
    }

    private function tripWithAbsences(string $start, TripState $state = TripState::CONFIRMED,
        PritomnostAbsenceConfirmedStatus $confirmation = PritomnostAbsenceConfirmedStatus::UNCONFIRMED): BusinessTrip
    {
        $traveller = User::factory()->employee()->create();
        PritomnostUser::factory()->matching($traveller)->create();
        $trip = BusinessTrip::factory()->for($traveller)
            ->between(Carbon::parse($start.' 08:00'), Carbon::parse($start.' 18:00')->addDay())->create(['state' => $state]);
        $this->assertFalse(app(PritomnostGateway::class)->recordTripAbsences($trip, $confirmation)->failed());

        return $trip;
    }

    private function approvedDays(BusinessTrip $trip): int
    {
        return PritomnostAbsence::where('cesty_id', $trip->id)->where('confirmation', 1)->count();
    }
}
