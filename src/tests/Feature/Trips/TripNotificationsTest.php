<?php

namespace Tests\Feature\Trips;

use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Who gets an e-mail when something happens to a trip.
 */
class TripNotificationsTest extends DatabaseTestCase
{
    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->secretariat = User::factory()->secretariat()->create();
    }

    public function test_secretariat_is_told_about_a_new_trip(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $this->assertOnlyMailWentTo($this->secretariat, 'emails.new_trip_admin');
    }

    public function test_every_secretariat_account_is_told(): void
    {
        $secondSecretariat = User::factory()->secretariat()->create();
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        Mail::assertSent(SimpleMail::class, 2);
        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($secondSecretariat->email));
    }

    public function test_a_member_of_the_secretariat_is_not_told_about_their_own_trip(): void
    {
        $colleague = User::factory()->secretariat()->create();

        $this->actingAs($this->secretariat)->post(route('trip.store'), TripForm::filledInFor($this->secretariat));

        $this->assertOnlyMailWentTo($colleague, 'emails.new_trip_admin');
    }

    public function test_a_deactivated_member_of_the_secretariat_gets_no_mail(): void
    {
        User::factory()->secretariat()->inactive()->create();
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller));

        $this->assertOnlyMailWentTo($this->secretariat, 'emails.new_trip_admin');
    }

    public function test_secretariat_is_told_when_a_trip_is_edited_or_reported(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->put(route('trip.update', $trip), TripForm::reportFor($trip));

        $this->assertOnlyMailWentTo($this->secretariat, 'emails.updated_trip_admin');
    }

    public function test_secretariat_is_told_about_a_note(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => 'Poznámka.']);

        $this->assertOnlyMailWentTo($this->secretariat, 'emails.new_note_admin');
    }

    public function test_secretariat_is_told_about_a_cancellation_request(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.request-cancel', $trip), ['cancellation_reason' => 'Dôvod.']);

        $this->assertOnlyMailWentTo($this->secretariat, 'emails.cancellation_request_admin');
    }

    public function test_traveller_is_asked_to_sign_when_the_trip_is_confirmed(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($this->secretariat)->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        $this->assertOnlyMailWentTo($trip->user, 'emails.sign_request_user');
    }

    public function test_traveller_is_told_when_the_trip_is_cancelled(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($this->secretariat)->put(route('trip.cancel', $trip));

        $this->assertOnlyMailWentTo($trip->user, 'emails.cancellation_user');
    }

    public function test_traveller_is_asked_to_sign_the_accounting_when_the_trip_is_closed(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->actingAs($this->secretariat)->put(route('trip.close', $trip));

        $this->assertOnlyMailWentTo($trip->user, 'emails.accounting_sign_request_user');
    }

    public function test_a_refused_action_sends_nothing(): void
    {
        $trip = BusinessTrip::factory()->completed()->create();

        $this->actingAs($this->secretariat)->put(route('trip.confirm', $trip), ['sofia_id' => '2026-0042']);

        Mail::assertNothingSent();
    }

    private function assertOnlyMailWentTo(User $recipient, string $template): void
    {
        Mail::assertSent(SimpleMail::class, 1);
        Mail::assertSent(
            SimpleMail::class,
            fn (SimpleMail $mail) => $mail->hasTo($recipient->email) && $mail->viewTemplate === $template
        );
    }
}
