<?php

namespace App\Enums;

/**
 * The roles that add permissions to an account; a person may have several. Planning one's own trips needs none.
 * Who has a role is in the database (spatie tables, the role name is the value here), what it allows is here.
 */
enum Role: string
{
    case SECRETARIAT = 'secretariat';
    case MANAGEMENT = 'management';
    case ADMIN = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::SECRETARIAT => __('Sekretariát'),
            self::MANAGEMENT => __('Vedenie'),
            self::ADMIN => __('Admin'),
        };
    }

    public function grants(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** @return list<Permission> */
    private function permissions(): array
    {
        return match ($this) {
            self::SECRETARIAT => [
                Permission::VIEW_ALL_TRIPS,
                Permission::PROCESS_TRIPS,
                Permission::MANAGE_PEOPLE,
                Permission::MANAGE_SETTINGS,
            ],
            self::MANAGEMENT => [Permission::VIEW_ALL_TRIPS],
            self::ADMIN => Permission::cases(),
        };
    }
}
