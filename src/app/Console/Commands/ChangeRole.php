<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Gives a role to an account, or takes it away. For the administrator of the server: it is how the first admin
 * of an installation is appointed.
 */
class ChangeRole extends Command
{
    protected $signature = 'cesty:role
                            {username : The login of the account}
                            {role : secretariat, management or admin}
                            {--remove : Take the role away instead of giving it}';

    protected $description = 'Gives a role (secretariat, management, admin) to an account, or takes it away.';

    public function handle(): int
    {
        $role = Role::tryFrom($this->argument('role'));
        if ($role === null) {
            $this->error('Unknown role. Choose one of: '.implode(', ', array_column(Role::cases(), 'value')).'.');

            return self::FAILURE;
        }

        $user = User::where('username', $this->argument('username'))->first();
        if ($user === null) {
            $this->error('There is no account with this username.');

            return self::FAILURE;
        }

        $others = $user->accessRoles()->reject(static fn (Role $held) => $held === $role);
        $user->changeRoles($this->option('remove') ? $others : $others->push($role));

        $roles = $user->accessRoles()->map(static fn (Role $held) => $held->value)->join(', ');
        $this->info("Roles of {$user->username}: ".($roles === '' ? 'none' : $roles).'.');

        return self::SUCCESS;
    }
}
