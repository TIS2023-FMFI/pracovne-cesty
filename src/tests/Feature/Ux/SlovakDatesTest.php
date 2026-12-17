<?php

namespace Tests\Feature\Ux;

use App\Mail\MailMessageTexts;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;

/**
 * What the application shows of a date is written the Slovak way.
 */
class SlovakDatesTest extends DatabaseTestCase
{
    public function test_the_list_shows_the_dates_of_a_trip_the_slovak_way(): void
    {
        $secretariat = User::factory()->secretariat()->create();
        BusinessTrip::factory()->between(Carbon::create(2026, 12, 3, 8, 0), Carbon::create(2026, 12, 5, 16, 0))->create();

        $html = $this->actingAs($secretariat)->get(route('homepage', ['filter' => 'all', 'year' => 'all']))->getContent();

        $this->assertStringContainsString('3. 12. 2026 - 5. 12. 2026', $html);
    }

    public function test_the_trip_page_shows_the_days_of_the_trip_the_slovak_way(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->between(Carbon::create(2026, 12, 3, 8, 0), Carbon::create(2026, 12, 4, 16, 0))->create();

        $html = $this->actingAs($trip->user)->get(route('trip.edit', $trip))->getContent();

        $this->assertStringContainsString('<td>3. 12. 2026</td>', $html);
    }

    public function test_a_reminder_tells_the_end_of_the_trip_the_slovak_way(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::now()->setTime(12, 0));
        $end = Carbon::yesterday()->setTime(16, 30);
        BusinessTrip::factory()->confirmed()->between($end->copy()->subDays(2), $end)->create();

        $this->artisan('trip-reports:send-reminders');

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => str_contains($mail->messageText, $end->day.'. '.$end->month.'. '.$end->year.' 16:30'));
    }

    public function test_mail_texts_about_a_trip_tell_its_start_the_slovak_way(): void
    {
        $trip = BusinessTrip::factory()->between(Carbon::create(2026, 12, 3, 8, 5), Carbon::create(2026, 12, 4, 16, 0))->create();

        $this->assertStringContainsString('3. 12. 2026 08:05', MailMessageTexts::getDefaultMessageTextAdmin($trip));
        $this->assertStringContainsString('3. 12. 2026 08:05', MailMessageTexts::aboutTrip($trip, 'bola stornovaná.'));
    }
}
