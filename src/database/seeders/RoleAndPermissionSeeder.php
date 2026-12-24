<?php

namespace Database\Seeders;

use App\Enums\Role as AccessRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleAndPermissionSeeder extends Seeder
{
    /** The migrations create the roles already; seeding again changes nothing. */
    public function run(): void
    {
        foreach (AccessRole::cases() as $role) {
            Role::findOrCreate($role->value);
        }
    }
}
