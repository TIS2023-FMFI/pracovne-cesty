<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Services\AbsenceApproval;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /** One gate per permission; a person has it when any of their roles grants it. */
    public function boot(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission, static fn (User $user) => $user->hasRoleGranting($permission));
        }
        Gate::define(AbsenceApproval::GATE, AbsenceApproval::isApprover(...));
    }
}
