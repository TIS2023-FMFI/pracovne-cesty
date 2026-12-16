<?php

namespace Tests\Feature\Auth;

use App\Enums\UserType;
use App\Models\InvitationLink;
use App\Models\PritomnostUser;
use App\Models\User;
use Tests\DatabaseTestCase;

class RegistrationTest extends DatabaseTestCase
{
    public function test_invited_person_registers_with_the_token(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->post(route('user.register-submit'), $this->registrationForm($link));

        $user = User::where('email', $link->email)->sole();
        $this->assertSame(UserType::EXTERN, $user->user_type);
        $this->assertNull($user->personal_id, 'only people in Pritomnost have a number linking them (1.6.7)');
        $this->assertEmpty($user->getRoleNames(), 'A new account only travels, it has no role.');
        $this->assertTrue($link->fresh()->used);
        $response->assertRedirect(route('homepage'));
    }

    public function test_the_invited_email_alone_is_not_enough(): void
    {
        $link = InvitationLink::factory()->pending()->create();
        $form = $this->registrationForm($link, ['email' => $link->email]);
        unset($form['token']);

        $response = $this->post(route('user.register-submit'), $form);

        $response->assertForbidden();
        $this->assertSame(0, User::count());
    }

    public function test_a_posted_email_different_from_the_invitation_is_ignored(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $this->post(route('user.register-submit'), $this->registrationForm($link, ['email' => 'someone.else@example.com']));

        $this->assertSame($link->email, User::sole()->email);
    }

    public function test_used_invitation_is_rejected(): void
    {
        $link = InvitationLink::factory()->used()->create();

        $response = $this->post(route('user.register-submit'), $this->registrationForm($link));

        $response->assertForbidden();
        $this->assertSame(0, User::count());
    }

    public function test_expired_invitation_is_rejected(): void
    {
        $link = InvitationLink::factory()->expired()->create();

        $response = $this->post(route('user.register-submit'), $this->registrationForm($link));

        $response->assertForbidden();
        $this->assertSame(0, User::count());
    }

    public function test_password_shorter_than_eight_characters_is_rejected(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->post(route('user.register-submit'), $this->registrationForm($link, [
            'password' => 'short',
            'password_confirmation' => 'short',
        ]));

        $response->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_password_confirmation_mismatch_is_rejected(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->post(route('user.register-submit'), $this->registrationForm($link, [
            'password_confirmation' => 'different-password',
        ]));

        $response->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_failed_submission_does_not_flash_the_password_back(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->post(route('user.register-submit'), $this->registrationForm($link, [
            'username' => '',
        ]));

        $response->assertSessionHasErrors('username');
        $response->assertSessionHasInput('first_name');
        $response->assertSessionMissing('_old_input.password');
        $response->assertSessionMissing('_old_input.password_confirmation');
    }

    public function test_registration_form_carries_the_token_and_asks_for_password_confirmation(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->get(route('user.register', ['token' => $link->token]));

        $response->assertOk();
        $response->assertSee('name="token"', false);
        $response->assertSee('value="'.$link->token.'"', false);
        $response->assertSee('name="password_confirmation"', false);
    }

    public function test_an_already_used_invitation_link_explains_what_to_do(): void
    {
        $link = InvitationLink::factory()->used()->create();

        $this->get(route('user.register', ['token' => $link->token]))
            ->assertForbidden()
            ->assertSee('Pozvánka už bola použitá alebo jej platnosť vypršala.')
            ->assertSee('Ak už máte účet, prihláste sa.');
    }

    public function test_registration_form_is_refused_without_a_token(): void
    {
        $this->get(route('user.register'))->assertForbidden();
    }

    public function test_registration_form_is_refused_for_a_malformed_token(): void
    {
        $this->get(route('user.register', ['token' => ['not', 'a', 'string']]))->assertForbidden();
    }

    public function test_unknown_token_is_rejected(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->post(
            route('user.register-submit'),
            $this->registrationForm($link, ['token' => 'no-such-token'])
        );

        $response->assertForbidden();
        $this->assertSame(0, User::count());
    }

    public function test_malformed_token_is_rejected(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->post(
            route('user.register-submit'),
            $this->registrationForm($link, ['token' => [$link->token]])
        );

        $response->assertForbidden();
        $this->assertSame(0, User::count());
    }

    public function test_invitation_for_an_already_registered_email_creates_no_second_account(): void
    {
        $link = InvitationLink::factory()->pending()->create();
        User::factory()->extern()->create(['email' => $link->email]);

        $response = $this->post(route('user.register-submit'), $this->registrationForm($link));

        $response->assertSessionHasErrors('email');
        $this->assertSame(1, User::count());
    }

    public function test_somebody_who_got_into_pritomnost_since_the_invitation_logs_in_there(): void
    {
        $link = InvitationLink::factory()->pending()->create();
        PritomnostUser::factory()->create(['email' => $link->email]);

        $this->post(route('user.register-submit'), $this->registrationForm($link))->assertSessionHasErrors('email');

        $this->assertSame(0, User::count());
    }

    private function registrationForm(InvitationLink $link, array $overrides = []): array
    {
        return array_merge([
            'token' => $link->token,
            'first_name' => 'Jana',
            'last_name' => 'Novakova',
            'username' => 'jana.novakova',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'user_types' => UserType::EXTERN->value,
        ], $overrides);
    }
}
