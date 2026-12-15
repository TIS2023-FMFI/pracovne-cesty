<?php

namespace Tests\Feature\Auth;

use App\Enums\PritomnostAbsenceConfirmedStatus;
use App\Enums\PritomnostUserStatus;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Exceptions\PritomnostAccountNeedsLinking;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Models\User;
use App\Services\PritomnostGateway;
use Tests\DatabaseTestCase;

/**
 * At every login the account is brought in line with Pritomnost (PritomnostGateway::syncUser).
 */
class PritomnostAccountSyncTest extends DatabaseTestCase
{
    /** Personal numbers from here up are placeholders the application hands out; Pritomnost accounts with them are not taken over. */
    private const FIRST_PLACEHOLDER_PERSONAL_ID = '10790002';

    public function test_name_e_mail_and_password_are_taken_over_from_pritomnost(): void
    {
        $user = User::factory()->employee()->create();
        $pritomnostUser = PritomnostUser::factory()->matching($user)->create([
            'name' => 'Jana', 'surname' => 'Nová', 'email' => 'jana.nova@example.com', 'password' => 'hash-from-pritomnost',
        ]);

        $this->assertTrue($this->pritomnost()->syncUser($pritomnostUser->username));

        $user->refresh();
        $this->assertSame(['Jana', 'Nová', 'jana.nova@example.com', 'hash-from-pritomnost'],
            [$user->first_name, $user->last_name, $user->email, $user->password]);
    }

    public function test_a_deactivated_account_stays_deactivated(): void
    {
        $user = User::factory()->employee()->inactive()->create();
        $pritomnostUser = PritomnostUser::factory()->matching($user)->create();

        $this->pritomnost()->syncUser($pritomnostUser->username);

        $this->assertSame(UserStatus::INACTIVE, $user->fresh()->status);
    }

    public function test_a_new_account_of_a_disabled_pritomnost_user_is_inactive(): void
    {
        $pritomnostUser = PritomnostUser::factory()->create(['status' => PritomnostUserStatus::DISABLED]);

        $this->pritomnost()->syncUser($pritomnostUser->username);

        $user = User::where('username', $pritomnostUser->username)->sole();
        $this->assertSame(UserStatus::INACTIVE, $user->status);
        $this->assertSame(UserType::EMPLOYEE, $user->user_type);
    }

    public function test_a_pritomnost_account_with_a_placeholder_personal_number_is_not_taken_over(): void
    {
        $pritomnostUser = PritomnostUser::factory()->create(['personal_id' => self::FIRST_PLACEHOLDER_PERSONAL_ID]);

        $this->assertFalse($this->pritomnost()->syncUser($pritomnostUser->username));

        $this->assertNull(User::where('username', $pritomnostUser->username)->first());
    }

    public function test_no_second_account_is_created_for_an_e_mail_that_differs_only_in_case(): void
    {
        User::factory()->extern()->create(['email' => 'radovan.gregor@example.com']);
        $pritomnostUser = PritomnostUser::factory()->create(['email' => 'Radovan.Gregor@example.com']);

        $this->expectException(PritomnostAccountNeedsLinking::class);

        try {
            $this->pritomnost()->syncUser($pritomnostUser->username);
        } finally {
            $this->assertSame(1, User::count());
        }
    }

    public function test_an_unknown_username_changes_nothing(): void
    {
        $this->assertFalse($this->pritomnost()->syncUser('nobody'));

        $this->assertSame(0, User::count());
    }

    public function test_absences_are_not_written_for_a_traveller_outside_pritomnost(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->assertTrue($this->pritomnost()->recordTripAbsences($trip, PritomnostAbsenceConfirmedStatus::UNCONFIRMED)->failed());
        $this->assertTrue($this->pritomnost()->removeTripAbsences($trip)->failed());
        $this->assertTrue($this->pritomnost()->moveTripAbsences($trip)->failed());
    }

    private function pritomnost(): PritomnostGateway
    {
        return app(PritomnostGateway::class);
    }
}
