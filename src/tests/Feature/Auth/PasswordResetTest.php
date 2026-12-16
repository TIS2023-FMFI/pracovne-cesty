<?php

namespace Tests\Feature\Auth;

use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\DatabaseTestCase;

/**
 * Only people with a local account (externs and students) reset their password here;
 * everybody else has it in Pritomnost.
 */
class PasswordResetTest extends DatabaseTestCase
{
    private const NEW_PASSWORD = 'nove-heslo-123';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_a_local_account_gets_a_reset_link(): void
    {
        $extern = User::factory()->extern()->create();

        $response = $this->post(route('password.email'), ['email' => $extern->email]);

        $response->assertSessionHas('status');
        Notification::assertSentTo($extern, ResetPassword::class);
    }

    public function test_an_employee_is_sent_to_pritomnost_instead(): void
    {
        $employee = User::factory()->employee()->create();
        PritomnostUser::factory()->matching($employee)->create();

        $response = $this->post(route('password.email'), ['email' => $employee->email]);

        $response->assertRedirect(route('homepage'));
        $response->assertSessionHas('warning');
        Notification::assertNothingSent();
    }

    public function test_where_the_password_is_kept_is_told_by_the_link_not_by_the_type(): void
    {
        Notification::fake();
        $linkedStudent = User::factory()->student()->create();
        PritomnostUser::factory()->matching($linkedStudent)->create();
        $employeeOnlyHere = User::factory()->employee()->create();

        $this->post(route('password.email'), ['email' => $linkedStudent->email])->assertSessionHas('warning');
        $this->post(route('password.email'), ['email' => $employeeOnlyHere->email])->assertSessionHas('status');
    }

    public function test_an_unknown_address_is_reported(): void
    {
        $response = $this->post(route('password.email'), ['email' => 'nobody@example.com']);

        $response->assertSessionHasErrors('email');
        Notification::assertNothingSent();
    }

    public function test_the_reset_form_shows_for_a_token(): void
    {
        $this->get(route('password.reset', ['token' => 'abc']))->assertOk()->assertViewIs('reset-password');
    }

    public function test_a_valid_token_sets_the_new_password(): void
    {
        $extern = User::factory()->extern()->create();
        $token = Password::createToken($extern);

        $response = $this->post(route('password.update'), [
            'token' => $token, 'email' => $extern->email,
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ]);

        $response->assertRedirect(route('homepage'));
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $extern->fresh()->password));
    }

    public function test_a_wrong_token_changes_nothing(): void
    {
        $extern = User::factory()->extern()->create();
        $passwordBefore = $extern->password;

        $response = $this->post(route('password.update'), [
            'token' => 'wrong', 'email' => $extern->email,
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame($passwordBefore, $extern->fresh()->password);
    }

    public function test_the_new_password_must_be_long_enough_and_typed_twice(): void
    {
        $extern = User::factory()->extern()->create();
        $token = Password::createToken($extern);

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $extern->email, 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
        $this->post(route('password.update'), [
            'token' => $token, 'email' => $extern->email, 'password' => self::NEW_PASSWORD, 'password_confirmation' => 'different-123',
        ])->assertSessionHasErrors('password');
    }
}
