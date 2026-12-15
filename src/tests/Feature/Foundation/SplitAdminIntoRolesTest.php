<?php

namespace Tests\Feature\Foundation;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\DatabaseTestCase;

/** The migration that turns the old "admin" accounts into the secretariat and keeps the technical admins. */
class SplitAdminIntoRolesTest extends DatabaseTestCase
{
    private const OLD_TYPE_ADMIN = 4;

    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migration = require database_path('migrations/2026_12_15_120000_split_admin_into_roles.php');
        $this->migration->down();
    }

    public function test_each_kind_of_account_gets_its_role_and_type(): void
    {
        $secretariat = $this->oldAccount(self::OLD_TYPE_ADMIN, ['admin']);
        $technicalAdmin = $this->oldAccount(UserType::EMPLOYEE->value, ['admin', 'traveller']);
        $adminWhoStudies = $this->oldAccount(UserType::STUDENT->value, ['admin']);
        $traveller = $this->oldAccount(UserType::EXTERN->value, ['traveller']);

        $this->migration->up();

        $this->assertAccount(['secretariat'], UserType::EMPLOYEE, $secretariat);
        $this->assertAccount(['admin'], UserType::EMPLOYEE, $technicalAdmin);
        $this->assertAccount(['admin'], UserType::STUDENT, $adminWhoStudies);
        $this->assertAccount([], UserType::EXTERN, $traveller);
        $this->assertEqualsCanonicalizing(['secretariat', 'management', 'admin'], DB::table('roles')->pluck('name')->all());
    }

    public function test_going_back_restores_the_old_roles_and_types(): void
    {
        $secretariat = $this->oldAccount(self::OLD_TYPE_ADMIN, ['admin']);
        $technicalAdmin = $this->oldAccount(UserType::EMPLOYEE->value, ['admin', 'traveller']);
        $traveller = $this->oldAccount(UserType::EXTERN->value, ['traveller']);

        $this->migration->up();
        $this->migration->down();

        $this->assertSame([self::OLD_TYPE_ADMIN, ['admin']], $this->typeAndRoles($secretariat));
        $this->assertSame([UserType::EMPLOYEE->value, ['admin', 'traveller']], $this->typeAndRoles($technicalAdmin));
        $this->assertSame([UserType::EXTERN->value, ['traveller']], $this->typeAndRoles($traveller));
    }

    public function test_an_account_that_would_lead_to_somebody_elses_absences_stops_it(): void
    {
        $placeholder = $this->oldAccount(self::OLD_TYPE_ADMIN, ['admin'], ['personal_id' => '10790002']);
        $twoNumbers = $this->oldAccount(self::OLD_TYPE_ADMIN, ['admin'], ['personal_id' => '4321', 'personal_id_dochadzka' => 1234]);
        $this->oldAccount(self::OLD_TYPE_ADMIN, ['admin'], ['personal_id' => '5555', 'personal_id_dochadzka' => 5555]);

        try {
            $this->migration->up();
            $this->fail('The migration did not stop.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("{$placeholder}, {$twoNumbers}.", $e->getMessage());
        }

        $this->assertSame([self::OLD_TYPE_ADMIN, ['admin']], $this->typeAndRoles($placeholder));
    }

    /** @param  list<string>  $roles */
    private function oldAccount(int $type, array $roles, array $numbers = []): int
    {
        $id = User::factory()->employee()->create($numbers)->id;
        DB::table('users')->where('id', $id)->update(['user_type' => $type]);
        foreach ($roles as $role) {
            DB::table('model_has_roles')->insert([
                'role_id' => DB::table('roles')->where('name', $role)->value('id'), 'model_type' => User::class, 'model_id' => $id,
            ]);
        }

        return $id;
    }

    private function assertAccount(array $roles, UserType $type, int $id): void
    {
        $this->assertSame([$type->value, $roles], $this->typeAndRoles($id));
    }

    /** @return array{int, list<string>} */
    private function typeAndRoles(int $id): array
    {
        return [
            DB::table('users')->where('id', $id)->value('user_type'),
            DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'role_id')->where('model_id', $id)
                ->orderBy('name')->pluck('name')->all(),
        ];
    }
}
