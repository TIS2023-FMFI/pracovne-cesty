<?php

namespace Tests\Feature\Auth;

use App\Enums\UserType;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\DatabaseTestCase;

class LoginTest extends DatabaseTestCase
{
    public function test_user_without_pritomnost_account_logs_in_with_local_password(): void
    {
        $user = User::factory()->extern()->create(['password' => Hash::make('local-secret')]);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'local-secret']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->extern()->create(['password' => Hash::make('local-secret')]);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'wrong']);

        $this->assertGuest();
    }

    public function test_first_login_of_a_pritomnost_user_creates_an_employee_account(): void
    {
        $pritomnostUser = PritomnostUser::factory()->create(['password' => Hash::make('shared-secret')]);

        $this->post(route('user.login'), ['username' => $pritomnostUser->username, 'password' => 'shared-secret']);

        $user = User::where('personal_id', $pritomnostUser->personal_id)->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(UserType::EMPLOYEE, $user->user_type);
        $this->assertEmpty($user->getRoleNames(), 'A new account only travels, it has no role.');
    }

    public function test_first_login_of_a_pritomnost_user_whose_e_mail_has_an_invited_account_asks_for_linking(): void
    {
        $invited = User::factory()->extern()->inactive()->create(['email' => 'radovan.gregor@example.com']);
        $pritomnostUser = PritomnostUser::factory()->create([
            'email' => 'Radovan.Gregor@example.com', 'password' => Hash::make('shared-secret'),
        ]);

        $response = $this->post(route('user.login'), ['username' => $pritomnostUser->username, 'password' => 'shared-secret']);

        $response->assertRedirect();
        $response->assertSessionHas('warning', 'Váš účet treba prepojiť s Dochádzkou, obráťte sa na sekretariát.');
        $this->assertGuest();
        $this->assertSame([$invited->id], User::pluck('id')->all());
    }

    public function test_without_the_right_password_the_need_for_linking_is_not_revealed(): void
    {
        User::factory()->extern()->create(['email' => 'radovan.gregor@example.com']);
        $pritomnostUser = PritomnostUser::factory()->create([
            'email' => 'Radovan.Gregor@example.com', 'password' => Hash::make('shared-secret'),
        ]);

        $response = $this->post(route('user.login'), ['username' => $pritomnostUser->username, 'password' => 'wrong']);

        $response->assertSessionMissing('warning');
        $response->assertSessionHas('message', 'Zadané meno alebo heslo nie sú správne, alebo je Váš účet deaktivovaný.');
        $this->assertGuest();
    }

    public function test_login_of_a_known_pritomnost_user_takes_over_the_password_from_pritomnost(): void
    {
        $user = User::factory()->employee()->create(['password' => Hash::make('stale-secret')]);
        PritomnostUser::factory()->matching($user)->create(['password' => Hash::make('changed-in-pritomnost')]);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'changed-in-pritomnost']);

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::where('personal_id', $user->personal_id)->count());
    }
}
