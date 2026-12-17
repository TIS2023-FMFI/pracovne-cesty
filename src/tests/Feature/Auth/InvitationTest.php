<?php

namespace Tests\Feature\Auth;

use App\Enums\PritomnostUserStatus;
use App\Mail\SimpleMail;
use App\Models\InvitationLink;
use App\Models\PritomnostUser;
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

    public function test_an_address_with_an_active_account_is_not_invited_and_the_secretariat_is_warned(): void
    {
        User::factory()->extern()->create(['email' => 'registered@example.com']);

        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'registered@example.com;new@example.com']);

        $this->assertSame(['new@example.com'], InvitationLink::pluck('email')->all());
        Mail::assertSent(SimpleMail::class, 1);
        $response->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'už majú účet')
            && str_contains($warning, 'registered@example.com'));
    }

    public function test_somebody_who_logs_in_with_pritomnost_is_not_invited(): void
    {
        $inPritomnost = PritomnostUser::factory()->create(['email' => 'Eva@example.com']);
        PritomnostUser::factory()->create(['email' => 'left@example.com', 'status' => PritomnostUserStatus::DISABLED]);

        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'eva@example.com;left@example.com']);

        $this->assertSame(['left@example.com'], InvitationLink::pluck('email')->all());
        $response->assertSessionHas('warning', 'Pozvánka sa neposlala, títo ľudia sú v Prítomnosti a prihlásia sa menom a heslom z nej: eva@example.com');
    }

    // Production 16. 11. 2026: the address typed with capitals slipped past the check and the insert crashed (500).
    public function test_an_address_differing_only_in_letter_case_is_recognised_as_the_same_person(): void
    {
        User::factory()->extern()->create(['email' => 'jana.novak@example.com']);
        InvitationLink::factory()->used()->create(['email' => 'jana.novak@example.com']);

        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'Jana.Novak@example.com']);

        $response->assertRedirect();
        $this->assertSame(1, InvitationLink::count());
        Mail::assertNothingSent();
        $response->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'Jana.Novak@example.com'));
    }

    public function test_a_deactivated_account_is_not_invited_and_the_warning_says_to_activate_it(): void
    {
        User::factory()->extern()->inactive()->create(['email' => 'former@example.com']);

        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'former@example.com']);

        $this->assertSame(0, InvitationLink::count());
        Mail::assertNothingSent();
        $response->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'deaktivovaný')
            && str_contains($warning, 'Deaktivované účty')
            && str_contains($warning, 'former@example.com'));
    }

    public function test_an_earlier_invitation_without_an_account_is_renewed_and_sent_again(): void
    {
        $this->freezeTime();
        $expired = InvitationLink::factory()->expired()->create(['email' => 'late@example.com']);

        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'Late@example.com']);

        $renewed = InvitationLink::sole();
        $this->assertSame($expired->id, $renewed->id);
        $this->assertNotSame($expired->token, $renewed->token);
        $this->assertFalse($renewed->used);
        $this->assertSame(now()->addDays(self::DAYS_AN_INVITATION_IS_VALID)->toDateTimeString(), $renewed->expires_at->toDateTimeString());
        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo('late@example.com')
            && str_contains($mail->messageText, $renewed->token));
        $response->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'starý odkaz už neplatí')
            && str_contains($warning, 'late@example.com'));
    }

    public function test_the_same_address_typed_twice_is_invited_once(): void
    {
        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'jana@example.com; JANA@example.com']);

        $response->assertRedirect();
        $this->assertSame(['jana@example.com'], InvitationLink::pluck('email')->all());
        Mail::assertSent(SimpleMail::class, 1);
    }

    public function test_a_malformed_address_is_reported_and_skipped(): void
    {
        $response = $this->asSecretariat()->post(route('user.invite'), ['email' => 'not-an-address;ok@example.com']);

        $this->assertSame(['ok@example.com'], InvitationLink::pluck('email')->all());
        $response->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'not-an-address'));
    }

    // On production the link starts with the public address: see PublicLinksInMailsTest.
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
        return $this->actingAs(User::factory()->secretariat()->create());
    }
}
