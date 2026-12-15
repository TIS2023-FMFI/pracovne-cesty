<?php

namespace Tests\Feature\Access;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/** What each role adds to an account (2B.1). Everybody plans their own trips without any role. */
class RolePermissionsTest extends DatabaseTestCase
{
    /** @return array<string, array{list<Role>, list<Permission>}> */
    public static function roles(): array
    {
        $secretariat = [Permission::VIEW_ALL_TRIPS, Permission::PROCESS_TRIPS, Permission::MANAGE_PEOPLE, Permission::MANAGE_SETTINGS];

        return [
            'no role' => [[], []],
            'secretariat' => [[Role::SECRETARIAT], $secretariat],
            'management' => [[Role::MANAGEMENT], [Permission::VIEW_ALL_TRIPS]],
            'admin' => [[Role::ADMIN], Permission::cases()],
            'secretariat and management' => [[Role::SECRETARIAT, Role::MANAGEMENT], $secretariat],
        ];
    }

    /**
     * @param  list<Role>  $roles
     * @param  list<Permission>  $expected
     */
    #[DataProvider('roles')]
    public function test_the_permissions_of_the_roles_add_up(array $roles, array $expected): void
    {
        $user = User::factory()->employee()->create();
        $user->assignRole($roles);

        $granted = array_filter(Permission::cases(), static fn (Permission $permission) => $user->can($permission));

        $this->assertSame($expected, array_values($granted));
    }

    public function test_a_role_unknown_to_the_code_adds_nothing(): void
    {
        $user = User::factory()->employee()->create();
        $user->assignRole(\Spatie\Permission\Models\Role::create(['name' => 'traveller']));

        $this->assertFalse($user->can(Permission::VIEW_ALL_TRIPS));
    }
}
