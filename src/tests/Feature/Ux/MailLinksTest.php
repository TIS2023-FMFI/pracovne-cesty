<?php

namespace Tests\Feature\Ux;

use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Every e-mail about a trip carries a button that opens the trip.
 */
class MailLinksTest extends DatabaseTestCase
{
    private const LABEL = 'Otvoriť cestu';

    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->secretariat = User::factory()->secretariat()->create();
    }

    public function test_new_trip_mail_opens_the_trip(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $this->assertEveryMailOpens(BusinessTrip::firstOrFail(), 'emails.new_trip_admin');
    }

    public function test_updated_trip_mail_opens_the_trip(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));

        $this->assertEveryMailOpens($trip, 'emails.updated_trip_admin');
    }

    public function test_note_mail_opens_the_trip(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => 'Poznámka.']);

        $this->assertEveryMailOpens($trip, 'emails.new_note_admin');
    }

    public function test_cancellation_request_mail_opens_the_trip(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'Dôvod.']);

        $this->assertEveryMailOpens($trip, 'emails.cancellation_request_admin');
    }

    public function test_cancellation_mail_opens_the_trip(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($this->secretariat)->put(route('trip.cancel', $trip));

        $this->assertEveryMailOpens($trip, 'emails.cancellation_user');
    }

    public function test_sign_request_mail_opens_the_trip(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($this->secretariat)->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        $this->assertEveryMailOpens($trip, 'emails.sign_request_user');
    }

    public function test_accounting_sign_request_mail_opens_the_trip(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->actingAs($this->secretariat)->put(route('trip.close', $trip));

        $this->assertEveryMailOpens($trip, 'emails.accounting_sign_request_user');
    }

    public function test_report_reminders_open_the_trip(): void
    {
        $this->travelTo(Carbon::now()->setTime(12, 0));
        $trip = BusinessTrip::factory()->confirmed()->create([
            'datetime_start' => Carbon::yesterday()->subDay()->setTime(8, 0),
            'datetime_end' => Carbon::yesterday()->setTime(16, 0),
        ]);

        $this->artisan('trip-reports:send-reminders');

        $this->assertEveryMailOpens($trip, 'emails.trip_report_reminder_user');
    }

    public function test_report_deadline_reminders_open_the_trip(): void
    {
        $this->travelTo(Carbon::now()->setTime(12, 0));
        $trip = BusinessTrip::factory()->confirmed()->create([
            'datetime_start' => Carbon::now()->subDays(9)->setTime(8, 0),
            'datetime_end' => Carbon::now()->subDays(7)->setTime(16, 0),
        ]);

        $this->artisan('trip-reports:send-deadline-reminders');

        $this->assertEveryMailOpens($trip, 'emails.trip_report_reminder_user');
    }

    public function test_a_mail_without_a_url_renders_no_button(): void
    {
        $mail = new SimpleMail('Text.', 'a@example.com', 'emails.cancellation_user', 'Predmet');

        $this->assertNull($mail->actionUrl);
        $this->assertStringNotContainsString(self::LABEL, $mail->render());
    }

    private function assertEveryMailOpens(BusinessTrip $trip, string $template): void
    {
        $url = route('trip.edit', $trip);
        $sent = Mail::sent(SimpleMail::class, fn (SimpleMail $mail) => $mail->viewTemplate === $template);

        $this->assertNotEmpty($sent, "No $template mail was sent.");
        foreach ($sent as $mail) {
            $this->assertSame($url, $mail->actionUrl);
            $this->assertStringContainsString($url, $mail->render());
            $this->assertStringContainsString(self::LABEL, $mail->render());
        }
    }
}
