<?php

namespace Tests\Feature\Console;

use App\Enums\Role;
use App\Models\User;
use Tests\DatabaseTestCase;

/** php artisan cesty:role: how the administrator of the server gives a role to an account. */
class ChangeRoleTest extends DatabaseTestCase
{
    public function test_a_role_is_given_and_taken_away(): void
    {
        $user = User::factory()->secretariat()->create();

        $this->artisan('cesty:role', ['username' => $user->username, 'role' => 'admin'])->assertSuccessful();
        $this->assertEqualsCanonicalizing([Role::SECRETARIAT, Role::ADMIN], $user->fresh()->accessRoles()->all());

        $this->artisan('cesty:role', ['username' => $user->username, 'role' => 'admin', '--remove' => true])->assertSuccessful();
        $this->assertSame([Role::SECRETARIAT], $user->fresh()->accessRoles()->all());
    }

    public function test_an_unknown_role_or_account_is_refused(): void
    {
        $user = User::factory()->employee()->create();

        $this->artisan('cesty:role', ['username' => $user->username, 'role' => 'boss'])->assertFailed();
        $this->artisan('cesty:role', ['username' => 'nobody-here', 'role' => 'admin'])->assertFailed();
        $this->assertEmpty($user->fresh()->accessRoles());
    }
}
