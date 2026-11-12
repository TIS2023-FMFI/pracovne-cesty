<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

class LoginThrottleTest extends DatabaseTestCase
{
    private const LIMIT = 5;

    private const THROTTLE_MESSAGE = 'Príliš veľa pokusov o prihlásenie. Skúste to znova o minútu.';

    private function localUser(): User
    {
        return User::factory()->extern()->create(['password' => Hash::make('local-secret')]);
    }

    private function failLogins(string $username, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->post(route('user.login'), ['username' => $username, 'password' => 'wrong']);
        }
    }

    public function test_malformed_username_is_a_validation_error_not_a_crash(): void
    {
        $response = $this->post(route('user.login'), ['username' => ['a', 'b'], 'password' => 'whatever']);

        $response->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_correct_password_is_refused_once_the_limit_is_exceeded(): void
    {
        $user = $this->localUser();
        $this->failLogins($user->username, self::LIMIT);

        $response = $this->post(route('user.login'), ['username' => $user->username, 'password' => 'local-secret']);

        $this->assertGuest();
        $response->assertRedirect();
        $response->assertSessionHas('message', self::THROTTLE_MESSAGE);
    }

    public function test_login_works_below_the_limit(): void
    {
        $user = $this->localUser();
        $this->failLogins($user->username, self::LIMIT - 1);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'local-secret']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_limit_is_per_username(): void
    {
        $userA = $this->localUser();
        $userB = $this->localUser();
        $this->failLogins($userA->username, self::LIMIT);

        $this->post(route('user.login'), ['username' => $userB->username, 'password' => 'local-secret']);

        $this->assertAuthenticatedAs($userB);
    }

    public function test_username_key_is_case_insensitive(): void
    {
        $user = $this->localUser();
        $this->failLogins(strtoupper($user->username), 2);
        $this->failLogins(ucfirst($user->username), 3);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'local-secret']);

        $this->assertGuest();
    }

    public function test_login_works_again_after_the_minute_has_passed(): void
    {
        $user = $this->localUser();
        $this->failLogins($user->username, self::LIMIT);

        $this->travel(61)->seconds();
        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'local-secret']);

        $this->assertAuthenticatedAs($user);
    }
}
