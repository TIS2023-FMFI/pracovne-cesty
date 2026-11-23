<?php

namespace Tests\Feature\Console;

use App\Enums\TripState;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Support\SlovakDate;
use Database\Factories\BusinessTripFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;

class TripReportRemindersTest extends DatabaseTestCase
{
    private const REMINDER = 'trip-reports:send-reminders';

    private const DEADLINE_REMINDER = 'trip-reports:send-deadline-reminders';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        // The commands count in calendar days; a fixed midday keeps a run around midnight from shifting them.
        $this->travelTo(Carbon::now()->setTime(12, 0));
    }

    public function test_traveller_whose_confirmed_trip_ended_yesterday_is_reminded_to_file_the_report(): void
    {
        $trip = $this->tripThatEnded(1)->confirmed()->create();

        $this->artisan(self::REMINDER);

        $this->assertReminded($trip);
    }

    public function test_traveller_who_already_filed_the_report_is_not_reminded(): void
    {
        $trip = $this->tripThatEnded(1)->completed()->create();

        $this->artisan(self::REMINDER);

        $this->assertNotReminded($trip);
    }

    public function test_confirmed_trips_that_ended_today_or_two_days_ago_are_not_reminded(): void
    {
        $endedToday = $this->tripThatEnded(0)->confirmed()->create();
        $endedTwoDaysAgo = $this->tripThatEnded(2)->confirmed()->create();

        $this->artisan(self::REMINDER);

        $this->assertNotReminded($endedToday);
        $this->assertNotReminded($endedTwoDaysAgo);
    }

    public function test_new_and_cancelled_trips_that_ended_yesterday_are_not_reminded(): void
    {
        $new = $this->tripThatEnded(1)->inState(TripState::NEW)->create();
        $cancelled = $this->tripThatEnded(1)->cancelled()->create();
        $confirmed = $this->tripThatEnded(1)->confirmed()->create();

        $this->artisan(self::REMINDER);

        $this->assertNotReminded($new);
        $this->assertNotReminded($cancelled);
        $this->assertReminded($confirmed);
    }

    public function test_a_trip_that_cannot_be_reminded_does_not_stop_the_reminders_for_others(): void
    {
        Log::spy();
        $orphaned = $this->tripThatEnded(1)->confirmed()->create();
        $orphaned->user->delete();
        $trip = $this->tripThatEnded(1)->confirmed()->create();

        $this->artisan(self::REMINDER)->assertSuccessful();

        $this->assertReminded($trip);
        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context = []) => ($context['trip_id'] ?? null) === $orphaned->id)
            ->once();
    }

    public function test_a_trip_that_cannot_be_reminded_does_not_stop_the_deadline_reminders_for_others(): void
    {
        Log::spy();
        $orphaned = $this->tripThatEnded(7)->confirmed()->create();
        $orphaned->user->delete();
        $trip = $this->tripThatEnded(7)->confirmed()->create();

        $this->artisan(self::DEADLINE_REMINDER)->assertSuccessful();

        $this->assertReminded($trip);
        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context = []) => ($context['trip_id'] ?? null) === $orphaned->id)
            ->once();
    }

    public function test_deadline_reminder_goes_to_the_traveller_whose_confirmed_trip_ended_seven_days_ago(): void
    {
        $trip = $this->tripThatEnded(7)->confirmed()->create();

        $this->artisan(self::DEADLINE_REMINDER);

        $this->assertReminded($trip);
    }

    public function test_deadline_reminder_names_the_report_deadline_ten_days_after_the_trip_ended(): void
    {
        $trip = $this->tripThatEnded(7)->confirmed()->create();
        $deadline = SlovakDate::date($trip->datetime_end->copy()->addDays(10));

        $this->artisan(self::DEADLINE_REMINDER);

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($trip->user->email)
            && str_contains($mail->messageText, 'o 3 dni')
            && str_contains($mail->messageText, $deadline));
    }

    public function test_deadline_reminder_is_not_sent_four_days_after_the_trip_ended(): void
    {
        $trip = $this->tripThatEnded(4)->confirmed()->create();

        $this->artisan(self::DEADLINE_REMINDER);

        $this->assertNotReminded($trip);
    }

    public function test_deadline_reminder_is_not_sent_for_a_completed_trip_that_ended_seven_days_ago(): void
    {
        $trip = $this->tripThatEnded(7)->completed()->create();

        $this->artisan(self::DEADLINE_REMINDER);

        $this->assertNotReminded($trip);
    }

    public function test_deadline_reminder_is_not_sent_for_a_confirmed_trip_that_ended_yesterday(): void
    {
        $trip = $this->tripThatEnded(1)->confirmed()->create();

        $this->artisan(self::DEADLINE_REMINDER);

        $this->assertNotReminded($trip);
    }

    private function tripThatEnded(int $daysAgo): BusinessTripFactory
    {
        $end = Carbon::now()->subDays($daysAgo)->setTime(12, 0);

        return BusinessTrip::factory()->between($end->copy()->subDays(2), $end);
    }

    private function assertReminded(BusinessTrip $trip): void
    {
        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($trip->user->email));
    }

    private function assertNotReminded(BusinessTrip $trip): void
    {
        Mail::assertNotSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($trip->user->email));
    }
}
