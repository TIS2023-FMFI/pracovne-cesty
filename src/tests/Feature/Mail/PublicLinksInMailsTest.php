<?php

namespace Tests\Feature\Mail;

use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\DatabaseTestCase;

/**
 * On production the application lives at http://localhost:8097 behind the main Apache, which rewrites that
 * address into the public one only in pages, never in e-mails (15 Dec 2026: a cancellation mail led to
 * http://localhost:8097/trips/442/edit). Every link in an e-mail starts with the public address instead.
 */
class PublicLinksInMailsTest extends DatabaseTestCase
{
    private const PUBLIC_URL = 'https://kempelen.example.org/cesty';

    protected function setUp(): void
    {
        parent::setUp();

        config(['cesty.public_url' => self::PUBLIC_URL]);
        Mail::fake();
        User::factory()->secretariat()->create(); // the secretariat, who gets the mail about a note
    }

    public function test_a_trip_mail_links_to_the_public_address(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => 'Poznámka.']);

        Mail::assertSent(SimpleMail::class,
            fn (SimpleMail $mail) => $mail->actionUrl === self::PUBLIC_URL."/trips/{$trip->id}/edit"
                && str_contains($mail->render(), self::PUBLIC_URL."/trips/{$trip->id}/edit"));
    }

    public function test_a_reminder_sent_by_the_scheduler_links_to_the_public_address(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create([
            'datetime_start' => Carbon::yesterday()->subDay()->setTime(8, 0),
            'datetime_end' => Carbon::yesterday()->setTime(16, 0),
        ]);

        $this->artisan('trip-reports:send-reminders')->assertSuccessful();

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->actionUrl === self::PUBLIC_URL."/trips/{$trip->id}/edit");
    }

    public function test_a_reminder_does_not_repeat_the_path_the_application_url_already_has(): void
    {
        // The scheduler has no request: it builds links on APP_URL, which on production is the public address
        URL::forceRootUrl(self::PUBLIC_URL);
        $trip = BusinessTrip::factory()->confirmed()->create([
            'datetime_start' => Carbon::yesterday()->subDay()->setTime(8, 0),
            'datetime_end' => Carbon::yesterday()->setTime(16, 0),
        ]);

        $this->artisan('trip-reports:send-reminders')->assertSuccessful();

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->actionUrl === self::PUBLIC_URL."/trips/{$trip->id}/edit");
    }

    public function test_an_invitation_links_to_the_public_address(): void
    {
        $this->actingAs(User::factory()->secretariat()->create())->post(route('user.invite'), ['email' => 'jana@example.com']);

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => str_contains($mail->messageText, self::PUBLIC_URL.'/user/register?token='));
    }

    public function test_a_password_reset_links_to_the_public_address(): void
    {
        Notification::fake();
        $extern = User::factory()->extern()->create();

        $this->post(route('password.email'), ['email' => $extern->email]);

        Notification::assertSentTo($extern, ResetPassword::class,
            fn (ResetPassword $reset) => str_starts_with($reset->toMail($extern)->actionUrl, self::PUBLIC_URL.'/user/reset-password/'));
    }

    public function test_without_a_public_address_the_links_stay_as_the_application_builds_them(): void
    {
        config(['cesty.public_url' => null]);
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => 'Poznámka.']);

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->actionUrl === route('trip.edit', $trip));
    }
}
