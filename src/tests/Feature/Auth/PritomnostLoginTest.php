<?php

namespace Tests\Feature\Auth;

use App\Enums\PritomnostUserStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\AccountOperation;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/** Who is in Pritomnost logs in with the username and the password kept there (2C, rules P1 to P7). */
class PritomnostLoginTest extends DatabaseTestCase
{
    private const DOCTORAL_NUMBER = '10790031';

    private const REFUSED = 'Zadané meno alebo heslo nie sú správne, alebo je Váš účet deaktivovaný.';

    private const NEEDS_LINKING = 'Váš účet treba prepojiť s Prítomnosťou, obráťte sa na sekretariát.';

    private const USE_PRITOMNOST = 'Váš účet je prepojený s Prítomnosťou. Prihláste sa menom a heslom z Prítomnosti.';

    public function test_the_name_and_the_e_mail_are_taken_over_but_not_the_password(): void
    {
        $user = User::factory()->employee()->create(['password' => Hash::make('old-secret')]);
        $inPritomnost = $this->inPritomnost(['personal_id' => $user->personal_id, 'name' => 'Jana', 'surname' => 'Nová', 'email' => 'jana.nova@example.com']);
        $passwordBefore = $user->fresh()->password;

        $this->logIn($inPritomnost);

        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertSame(['Jana', 'Nová', 'jana.nova@example.com', $inPritomnost->username, $passwordBefore],
            [$user->first_name, $user->last_name, $user->email, $user->username, $user->password]);
    }

    public function test_the_first_login_of_a_doctoral_student_creates_their_account(): void
    {
        $this->logIn($this->inPritomnost(['personal_id' => self::DOCTORAL_NUMBER]));

        $user = User::where('personal_id', self::DOCTORAL_NUMBER)->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(UserType::PHD_STUDENT, $user->user_type);
    }

    public function test_the_number_a_placeholder_used_to_be_belongs_to_its_owner_in_pritomnost(): void
    {
        $this->logIn($this->inPritomnost(['personal_id' => '10790004']));

        $this->assertAuthenticatedAs(User::where('personal_id', '10790004')->sole());
    }

    public function test_a_wrong_password_creates_no_account(): void
    {
        $this->logIn($this->inPritomnost(), 'wrong')->assertSessionHas('message', self::REFUSED);

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_a_password_that_is_no_hash_is_a_wrong_password(): void
    {
        $this->logIn($this->inPritomnost(['password' => 'plain-text']), 'plain-text')->assertSessionHas('message', self::REFUSED);

        $this->assertGuest();
    }

    public function test_who_is_disabled_in_pritomnost_does_not_log_in(): void
    {
        $user = User::factory()->employee()->create();
        $known = $this->inPritomnost(['personal_id' => $user->personal_id, 'status' => PritomnostUserStatus::DISABLED]);

        $this->logIn($known)->assertSessionHas('message', self::REFUSED);
        $this->logIn($this->inPritomnost(['status' => PritomnostUserStatus::DISABLED]));

        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_an_account_deactivated_here_stays_deactivated(): void
    {
        $user = User::factory()->employee()->inactive()->create();

        $this->logIn($this->inPritomnost(['personal_id' => $user->personal_id]))->assertSessionHas('message', self::REFUSED);

        $this->assertGuest();
        $this->assertSame(UserStatus::INACTIVE, $user->fresh()->status);
    }

    public function test_the_type_the_secretariat_chose_stays(): void
    {
        $user = User::factory()->phdStudent()->create();

        $this->logIn($this->inPritomnost(['personal_id' => $user->personal_id]));

        $this->assertSame(UserType::PHD_STUDENT, $user->fresh()->user_type);
    }

    public function test_an_account_with_the_same_e_mail_and_surname_is_linked_by_the_first_login(): void
    {
        $invited = User::factory()->student()->create(['personal_id' => null, 'last_name' => 'Nováková', 'email' => 'eva@example.com', 'username' => 'eva-invited']);

        $this->logIn($this->inPritomnost(['personal_id' => self::DOCTORAL_NUMBER, 'surname' => 'NOVAKOVA', 'email' => 'Eva@example.com', 'username' => 'eva']));

        $this->assertAuthenticatedAs($invited);
        $invited->refresh();
        $this->assertSame([self::DOCTORAL_NUMBER, UserType::PHD_STUDENT, 'eva'], [$invited->personal_id, $invited->user_type, $invited->username]);
        $this->assertSame(1, User::count());
        $before = AccountOperation::sole()->details['before'];
        $this->assertSame([null, UserType::STUDENT->value, 'eva-invited'], [$before['personal_id'], $before['user_type'], $before['username']]);
        $this->assertArrayNotHasKey('password', $before);
    }

    public function test_the_account_of_a_former_doctoral_student_follows_them_to_their_new_number(): void
    {
        $old = $this->inPritomnost(['personal_id' => self::DOCTORAL_NUMBER, 'email' => 'old@example.com', 'status' => PritomnostUserStatus::DISABLED]);
        $user = User::factory()->phdStudent()->create(['personal_id' => $old->personal_id, 'last_name' => 'Malý', 'email' => 'maly@example.com']);

        $this->logIn($this->inPritomnost(['personal_id' => '10708600', 'surname' => 'Malý', 'email' => 'maly@example.com']));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['10708600', UserType::EMPLOYEE], [$user->fresh()->personal_id, $user->fresh()->user_type]);
    }

    /** The e-mail in Pritomnost is changed there without any check, so it alone must not open the account of somebody else. */
    #[DataProvider('doubtfulAccounts')]
    public function test_a_doubtful_account_is_never_linked_by_a_login(array $account, ?Role $role = null, bool $linkedToOther = false): void
    {
        $user = User::factory()->extern()->create($account + ['personal_id' => null, 'last_name' => 'Nový', 'email' => 'novy@example.com']);
        if ($role !== null) {
            $user->assignRole($role);
        }
        if ($linkedToOther) {
            $user->update(['personal_id' => $this->inPritomnost()->personal_id]);
        }
        $before = $user->fresh()->getAttributes();

        $this->logIn($this->inPritomnost(['surname' => 'Nový', 'email' => 'novy@example.com']))->assertSessionHas('warning', self::NEEDS_LINKING);

        $this->assertGuest();
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertSame(1, User::count());
    }

    public static function doubtfulAccounts(): array
    {
        return [
            'another surname' => [['last_name' => 'Iný']],
            'deactivated' => [['status' => UserStatus::INACTIVE]],
            'secretariat' => [[], Role::SECRETARIAT],
            'management' => [[], Role::MANAGEMENT],
            'admin' => [[], Role::ADMIN],
            'linked to somebody else' => [[], null, true],
        ];
    }

    public function test_without_the_right_password_the_need_for_linking_is_not_revealed(): void
    {
        User::factory()->extern()->create(['email' => 'novy@example.com', 'last_name' => 'Iný']);

        $this->logIn($this->inPritomnost(['email' => 'novy@example.com']), 'wrong')
            ->assertSessionMissing('warning')->assertSessionHas('message', self::REFUSED);
    }

    public function test_a_username_and_an_e_mail_of_another_account_are_not_taken_over(): void
    {
        $other = User::factory()->extern()->create(['personal_id' => null]);
        $user = User::factory()->employee()->create();
        $kept = [$user->username, $user->email];

        $this->logIn($this->inPritomnost(['personal_id' => $user->personal_id, 'username' => $other->username, 'email' => $other->email, 'name' => 'Nové']));

        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertSame([...$kept, 'Nové'], [$user->username, $user->email, $user->first_name]);
    }

    public function test_a_new_account_is_not_created_under_a_username_of_somebody_else(): void
    {
        $other = User::factory()->extern()->create(['personal_id' => null]);

        $this->logIn($this->inPritomnost(['username' => $other->username]))->assertSessionHas('warning', self::NEEDS_LINKING);

        $this->assertSame(1, User::count());
    }

    public function test_nobody_is_locked_out_by_the_same_username_in_pritomnost(): void
    {
        $extern = User::factory()->extern()->create(['personal_id' => null, 'password' => Hash::make('local-secret')]);

        $this->logIn($this->inPritomnost(['username' => $extern->username]), 'local-secret');

        $this->assertAuthenticatedAs($extern);
    }

    public function test_the_former_login_of_a_linked_account_leads_to_pritomnost(): void
    {
        $inPritomnost = $this->inPritomnost(['personal_id' => self::DOCTORAL_NUMBER]);
        $user = User::factory()->phdStudent()->create(['personal_id' => $inPritomnost->personal_id, 'password' => Hash::make('local-secret')]);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'local-secret'])->assertSessionHas('warning', self::USE_PRITOMNOST);
        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'wrong'])->assertSessionHas('message', self::REFUSED);

        $this->assertGuest();
    }

    public function test_a_person_without_a_number_never_gets_the_account_of_somebody_without_one(): void
    {
        $stranger = User::factory()->extern()->create(['personal_id' => null]);
        $before = $stranger->fresh()->getAttributes();

        $this->logIn($this->inPritomnost(['personal_id' => null]))->assertSessionHas('warning', self::NEEDS_LINKING);

        $this->assertGuest();
        $this->assertSame([1, $before], [User::count(), $stranger->fresh()->getAttributes()]);
    }

    public function test_no_second_account_is_created_for_somebody_who_seems_to_have_one(): void
    {
        $byNumber = $this->inPritomnost(['personal_id' => self::DOCTORAL_NUMBER]);
        User::factory()->extern()->create(['personal_id' => null, 'personal_id_dochadzka' => self::DOCTORAL_NUMBER]);
        $byName = $this->inPritomnost(['name' => 'Eva', 'surname' => 'Nová']);
        User::factory()->extern()->create(['personal_id' => null, 'first_name' => 'Éva', 'last_name' => 'Nova']);

        $this->logIn($byNumber)->assertSessionHas('warning', self::NEEDS_LINKING);
        $this->logIn($byName)->assertSessionHas('warning', self::NEEDS_LINKING);

        $this->assertSame(2, User::count());
    }

    public function test_a_namesake_with_their_own_link_is_in_nobodys_way(): void
    {
        $linked = $this->inPritomnost(['name' => 'Eva', 'surname' => 'Nová']);
        User::factory()->employee()->create(['personal_id' => $linked->personal_id, 'first_name' => 'Eva', 'last_name' => 'Nová']);

        $this->logIn($this->inPritomnost(['name' => 'Eva', 'surname' => 'Nová']));

        $this->assertAuthenticated();
        $this->assertSame(2, User::count());
    }

    public function test_a_new_password_in_pritomnost_ends_the_logins_with_the_old_one(): void
    {
        $person = $this->inPritomnost();
        User::factory()->extern()->create(['personal_id' => null, 'email' => $person->email, 'last_name' => $person->surname]);
        $recaller = auth()->guard()->getRecallerName();
        $cookie = $this->post(route('user.login'), ['username' => $person->username, 'password' => 'shared-secret', 'remember' => '1'])->getCookie($recaller)->getValue();
        $this->get(route('trip.create'))->assertOk();

        $this->onAnotherVisit();
        $this->withCookie($recaller, $cookie)->get(route('trip.create'))->assertOk();

        $person->forceFill(['password' => Hash::make('new-secret')])->save();
        auth()->forgetGuards();
        $this->get(route('trip.create'))->assertRedirect(route('homepage'));

        $this->onAnotherVisit();
        $this->withCookie($recaller, $cookie)->get(route('trip.create'))->assertRedirect(route('homepage'));
    }

    private function onAnotherVisit(): void
    {
        auth()->forgetGuards();
        session()->flush();
    }

    private function inPritomnost(array $data = []): PritomnostUser
    {
        return PritomnostUser::factory()->create($data + ['password' => Hash::make('shared-secret')]);
    }

    private function logIn(PritomnostUser $person, string $password = 'shared-secret'): TestResponse
    {
        return $this->post(route('user.login'), ['username' => $person->username, 'password' => $password]);
    }
}
