<?php

namespace Tests\Feature\Mail;

use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\DatabaseTestCase;

/**
 * Mails about a trip leave through the queue, which the scheduler empties every minute (O7). A mail server that
 * is down no longer fails the action: the mail is tried three times, then the failure is logged.
 */
class QueuedTripMailsTest extends DatabaseTestCase
{
    private BusinessTrip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        User::factory()->admin()->create(); // the secretariat, who gets the mail about a note
        $this->trip = BusinessTrip::factory()->create();
    }

    public function test_a_trip_mail_waits_in_the_queue_until_the_worker_sends_it(): void
    {
        Mail::fake();

        $this->addNote();

        Mail::assertNothingSent();
        $this->assertSame(1, DB::table('jobs')->count());

        $this->runWorker();

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->viewTemplate === 'emails.new_note_admin');
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_a_mail_server_that_is_down_does_not_fail_the_action(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP server is down'));

        $this->addNote()->assertSessionHas('message', 'Poznámka bola pridaná.');

        $this->assertSame('Poznámka k ceste.', $this->trip->fresh()->note);
    }

    public function test_a_mail_is_tried_three_times_and_then_the_failure_is_logged(): void
    {
        Mail::shouldReceive('to')->times(3)->andThrow(new RuntimeException('SMTP server is down'));
        Log::spy();
        $this->addNote();

        $this->runWorker();
        $this->travel(2)->minutes();
        $this->runWorker();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->travel(6)->minutes();
        $this->runWorker();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context) => $message === 'A trip mail could not be sent'
                && $context['trip_id'] === $this->trip->id
        )->once();
    }

    public function test_every_mail_listener_waits_in_the_queue(): void
    {
        $listeners = collect(File::files(app_path('Listeners')))
            ->map(fn ($file) => 'App\\Listeners\\'.$file->getFilenameWithoutExtension())
            ->filter(fn (string $class) => class_exists($class));

        $this->assertNotEmpty($listeners);
        foreach ($listeners as $listener) {
            $this->assertTrue(is_subclass_of($listener, ShouldQueue::class), "$listener does not wait in the queue.");
        }
    }

    private function addNote(): TestResponse
    {
        return $this->actingAs($this->trip->user)
            ->put(route('trip.add-comment', $this->trip), ['note' => 'Poznámka k ceste.']);
    }

    private function runWorker(): void
    {
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();
    }
}
