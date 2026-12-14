<?php

namespace Tests\Feature\Auth;

use App\Mail\SimpleMail;
use App\Models\InvitationLink;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;

/**
 * The secretariat invites people without a Pritomnost account; they register through the link in the e-mail.
 */
class InvitationTest extends DatabaseTestCase
{
    private const INVITATION_TEMPLATE = 'emails.registration_externist';

    private const DAYS_AN_INVITATION_IS_VALID = 7;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_each_invited_address_gets_its_own_link_by_e_mail(): void
    {
        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'jana@example.com; peter@example.com']);

        $response->assertSessionHas('message', fn (string $message) => str_contains($message, 'jana@example.com, peter@example.com'));
        $links = InvitationLink::orderBy('email')->get();
        $this->assertSame(['jana@example.com', 'peter@example.com'], $links->pluck('email')->all());
        $this->assertNotSame($links[0]->token, $links[1]->token);
        foreach ($links as $link) {
            Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($link->email)
                && $mail->viewTemplate === self::INVITATION_TEMPLATE
                && str_contains($mail->messageText, $link->token));
        }
    }

    public function test_an_invitation_is_valid_for_a_week(): void
    {
        $this->freezeTime();

        $this->asSecretariat()->post(route('user.invite'), ['email' => 'jana@example.com']);

        $this->assertSame(
            now()->addDays(self::DAYS_AN_INVITATION_IS_VALID)->toDateTimeString(),
            InvitationLink::sole()->expires_at->toDateTimeString()
        );
    }

    public function test_an_address_that_already_has_an_account_or_an_invitation_is_not_invited_again(): void
    {
        User::factory()->extern()->create(['email' => 'registered@example.com']);
        InvitationLink::factory()->pending()->create(['email' => 'invited@example.com']);

        $response = $this->asSecretariat()->post(route('user.invite'), [
            'email' => 'registered@example.com;invited@example.com;new@example.com',
        ]);

        $this->assertSame(['invited@example.com', 'new@example.com'], InvitationLink::orderBy('email')->pluck('email')->all());
        Mail::assertSent(SimpleMail::class, 1);
        $response->assertSessionHas('message', fn (string $message) => str_contains($message, 'registered@example.com')
            && str_contains($message, 'invited@example.com'));
    }

    public function test_a_malformed_address_is_reported_and_skipped(): void
    {
        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'not-an-address;ok@example.com']);

        $this->assertSame(['ok@example.com'], InvitationLink::pluck('email')->all());
        $response->assertSessionHas('message', fn (string $message) => str_contains($message, 'not-an-address'));
    }

    // Note (K3): the controller also rewrites the hard-coded address http://localhost:8097 to the production URL;
    // that rewrite should go once APP_URL is set correctly on the server. Here the link is simply the route.
    public function test_the_link_in_the_e_mail_leads_to_the_registration_form(): void
    {
        $this->asSecretariat()->post(route('user.invite'), ['email' => 'jana@example.com']);

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => str_contains($mail->messageText, route('user.register')));
    }

    public function test_only_the_secretariat_can_invite(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->post(route('user.invite'), ['email' => 'jana@example.com'])
            ->assertForbidden();

        $this->assertSame(0, InvitationLink::count());
    }

    private function asSecretariat(): static
    {
        return $this->actingAs(User::factory()->admin()->create());
    }
}
