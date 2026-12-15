<?php

namespace Tests\Feature\Mail;

use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\DatabaseTestCase;

/**
 * Mails about a trip leave through the queue, which the scheduler empties every minute (O7), one job per
 * recipient. A mail server that is down no longer fails the action: the mail is tried three times, then the
 * failure is logged.
 */
class QueuedTripMailsTest extends DatabaseTestCase
{
    private const NOTE = 'Poznámka k ceste.';

    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        // The secretariat, who gets the mail about a note: two people
        User::factory()->secretariat()->create(['email' => 'prva@example.com']);
        User::factory()->secretariat()->create(['email' => 'druha@example.com']);
        $this->trip = BusinessTrip::factory()->create();
    }

    public function test_a_trip_mail_waits_in_the_queue_until_the_worker_sends_it(): void
    {
        Mail::fake();

        $this->addNote();

        Mail::assertNothingSent();
        $this->assertSame(2, DB::table('jobs')->count());

        $this->runWorker();

        Mail::assertSent(SimpleMail::class, 2);
        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo('prva@example.com'));
        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo('druha@example.com'));
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_each_recipient_has_a_job_of_their_own_so_a_retry_does_not_repeat_the_others(): void
    {
        $this->addNote();

        $recipients = DB::table('jobs')->pluck('payload')
            ->map(fn (string $payload) => unserialize(json_decode($payload, true)['data']['command'])->mail->recipient)
            ->sort()->values()->all();

        $this->assertSame(['druha@example.com', 'prva@example.com'], $recipients);
    }

    public function test_the_mail_tells_the_trip_as_it_was_when_the_action_happened(): void
    {
        Mail::fake();
        $this->trip->update(['place' => 'Košice']);
        $this->addNote();
        $this->trip->update(['place' => 'Brno']);

        $this->runWorker();

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => str_contains($mail->messageText, 'Košice'));
        Mail::assertNotSent(SimpleMail::class, fn (SimpleMail $mail) => str_contains($mail->messageText, 'Brno'));
    }

    public function test_a_mail_server_that_is_down_fails_no_action_gets_three_attempts_and_is_then_logged(): void
    {
        $this->trip->user->update(['email' => 'cestujuci@example.com']);
        User::where('email', 'druha@example.com')->delete(); // one recipient keeps the count simple
        Mail::shouldReceive('to')->times(3)->andThrow(new RuntimeException('SMTP server is down'));
        Log::spy();

        $this->addNote()->assertSessionHas('message', 'Poznámka bola pridaná.');
        $this->assertSame(self::NOTE, $this->trip->fresh()->note);

        $this->runWorker();
        $this->travel(2)->minutes();
        $this->runWorker();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->travel(6)->minutes();
        $this->runWorker();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context) => $message === 'A mail could not be sent'
                && $context['recipient'] === 'prva@example.com'
        )->once();
    }

    public function test_no_listener_sends_a_mail_past_the_queue(): void
    {
        $sendingDirectly = collect(File::files(app_path('Listeners')))
            ->filter(fn ($file) => preg_match('/\bMail::/', $file->getContents()))
            ->map(fn ($file) => $file->getFilename())
            ->values()->all();

        $this->assertSame([], $sendingDirectly, 'Listeners hand their mails to DeliverMail.');
    }

    private function addNote(): TestResponse
    {
        return $this->actingAs($this->trip->user)
            ->put(route('trip.add-comment', $this->trip), ['note' => self::NOTE]);
    }

    private function runWorker(): void
    {
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();
    }
}
