<?php

namespace App\Http\Requests\Users;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The roles of a person after the change; whoever assigns roles cannot take that right from themself. */
class ChangeRolesRequest extends FormRequest
{
    private const ROLES = 'roles';

    public function rules(): array
    {
        return [
            self::ROLES => 'nullable|array',
            self::ROLES.'.*' => ['distinct', Rule::enum(Role::class)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->wouldLockThemselfOut()) {
                $validator->errors()->add(self::ROLES, __('Sebe nemôžete odobrať právo prideľovať roly; musí to urobiť iný admin.'));
            }
        }];
    }

    /** @return Collection<int, Role> */
    public function roles(): Collection
    {
        return collect($this->input(self::ROLES, []))->map(Role::from(...))->values();
    }

    private function wouldLockThemselfOut(): bool
    {
        return $this->route('person')->is($this->user())
            && ! $this->roles()->contains(static fn (Role $role) => $role->grants(Permission::ASSIGN_ROLES));
    }
}
