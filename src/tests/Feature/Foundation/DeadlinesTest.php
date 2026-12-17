<?php

namespace Tests\Feature\Foundation;

use App\Enums\TripType;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\Country;
use App\Models\InvitationLink;
use App\Models\User;
use App\Support\Deadlines;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * The deadlines live in config/cesty.php; a changed value changes what the application does.
 */
class DeadlinesTest extends DatabaseTestCase
{
    public function test_the_deadlines_default_to_the_rules_of_the_faculty(): void
    {
        $this->assertSame(10, Deadlines::reportDueDays());
        $this->assertSame(7, Deadlines::reportDeadlineReminderAfterDays());
        $this->assertSame(4, Deadlines::noticeWorkingDays(TripType::DOMESTIC));
        $this->assertSame(11, Deadlines::noticeWorkingDays(TripType::FOREIGN));
        $this->assertSame(7, Deadlines::invitationValidDays());
    }

    public function test_the_report_is_due_as_many_days_after_the_trip_as_configured(): void
    {
        config(['cesty.deadlines.report_due_days' => 3]);
        $trip = BusinessTrip::factory()->make(['datetime_end' => '2026-03-10 12:00:00']);

        $this->assertSame('2026-03-13', $trip->reportDueOn()->toDateString());
    }

    public function test_the_late_warning_names_the_configured_notice_and_judges_by_it(): void
    {
        config(['cesty.deadlines.domestic_notice_working_days' => 100, 'cesty.deadlines.foreign_notice_working_days' => 200]);

        $this->submitDomesticTripStartingIn(30)->assertSessionHas('warning', fn (?string $warning) => str_contains((string) $warning, 'minimálne 100 pracovných dní')
            && str_contains((string) $warning, 'a 200 pracovných dní pred začiatkom'));
    }

    public function test_an_invitation_is_valid_for_the_configured_number_of_days(): void
    {
        config(['cesty.deadlines.invitation_valid_days' => 2]);
        $this->freezeTime();

        $this->actingAs(User::factory()->secretariat()->create())->post(route('user.invite'), ['email' => 'jana@example.com']);

        $this->assertSame(now()->addDays(2)->toDateTimeString(), InvitationLink::sole()->expires_at->toDateTimeString());
    }

    public function test_the_report_reminder_goes_to_trips_that_ended_the_configured_number_of_days_ago(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::now()->setTime(12, 0));
        config(['cesty.deadlines.report_deadline_reminder_after_days' => 3]);
        $end = Carbon::now()->subDays(3)->setTime(12, 0);
        $trip = BusinessTrip::factory()->between($end->copy()->subDays(2), $end)->confirmed()->create();

        $this->artisan('trip-reports:send-deadline-reminders')->assertSuccessful();

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($trip->user->email)
            && str_contains($mail->messageText, 'o 7 dní'));
    }

    private function submitDomesticTripStartingIn(int $days)
    {
        $traveller = User::factory()->employee()->create();
        $startAt = Carbon::now()->addDays($days)->setTime(8, 0);

        return $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'country_id' => Country::getIdOf('Slovensko'),
            'datetime_start' => $startAt->format(TripForm::DATETIME_LOCAL_FORMAT),
            'datetime_end' => $startAt->copy()->addDays(2)->format(TripForm::DATETIME_LOCAL_FORMAT),
        ]));
    }
}
