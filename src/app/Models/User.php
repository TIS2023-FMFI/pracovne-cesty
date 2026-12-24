<?php

namespace App\Models;

use App\Casts\NormalizedIban;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\ValueObjects\Iban;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use CanResetPassword, HasFactory, HasRoles, Notifiable;

    protected $connection = 'cesty';

    protected $table = 'users';

    protected $hidden = ['password'];

    protected $casts = [
        'user_type' => UserType::class,
        'status' => UserStatus::class,
        'last_login' => 'datetime',
        'iban' => NormalizedIban::class,
    ];

    // Mass assignable attributes
    protected $fillable = [
        'first_name', 'last_name', 'academic_degrees', 'academic_degrees_after',
        'personal_id', 'department', 'address',
        'email', 'username', 'password', 'status',
        'iban', 'spp_user_type', 'personal_id_dochadzka',
    ];

    /**
     * Get the business trips associated with the user
     */
    public function businessTrips(): HasMany
    {
        return $this->hasMany(BusinessTrip::class, 'user_id');
    }

    /**
     * Get the user with the same personal ID in the DB for Pritomnost
     * (may be none in case the user is not registered in Pritomnost)
     */
    public function pritomnostUser(): HasOne
    {
        if ($this->user_type !== UserType::EMPLOYEE) {
            return $this->hasOne(PritomnostUser::class, 'personal_id', 'personal_id_dochadzka');
        }

        return $this->hasOne(PritomnostUser::class, 'personal_id', 'personal_id');
    }

    /** Whether any role of the account grants the permission; asked through the Gate of the permission. */
    public function hasRoleGranting(Permission $permission): bool
    {
        return $this->accessRoles()->contains(static fn (Role $role) => $role->grants($permission));
    }

    /** @return Collection<int, Role> */
    public function accessRoles(): Collection
    {
        return $this->getRoleNames()->map(Role::tryFrom(...))->filter()->values();
    }

    /** The active members of the secretariat: they get the mails about trips. */
    public function scopeSecretariat(Builder $query): void
    {
        $query->role(Role::SECRETARIAT)->where('status', UserStatus::ACTIVE);
    }

    public function fullName(): string
    {
        return $this->first_name.' '.$this->last_name;
    }

    /** The name as documents print it: "prof. RNDr. Roman Ďurikovič, PhD." */
    public function nameWithDegrees(): string
    {
        $name = trim(($this->academic_degrees ?? '').' '.$this->fullName());

        return filled($this->academic_degrees_after) ? $name.', '.$this->academic_degrees_after : $name;
    }

    /** All titles in one line, for documents that print them apart from the name: "prof. RNDr., PhD." */
    public function degrees(): string
    {
        return collect([$this->academic_degrees, $this->academic_degrees_after])->filter()->join(', ');
    }

    public static function getSortedByLastName(): Collection
    {
        return self::orderBy('last_name', 'asc')->get();
    }

    public static function updateIbanOfUserWithId($id, $newIban): bool
    {
        // A query update bypasses the attribute cast, so the account is normalised here
        $affectedRows = self::where('id', $id)->update(['iban' => (string) Iban::of((string) $newIban)]);

        return $affectedRows > 0;
    }

    public static function activateUserWithId($id): bool
    {
        $affectedRows = self::where('id', $id)->update(['status' => UserStatus::ACTIVE]);

        return $affectedRows > 0;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::ACTIVE;
    }

    public static function deactivateUserWithId($id): bool
    {
        $affectedRows = self::where('id', $id)->update(['status' => UserStatus::INACTIVE]);

        return $affectedRows > 0;
    }

    public static function getFullNameOfUserWithID($id): string
    {
        $user = self::where('id', $id)->first();
        if ($user == null) {
            return '';
        }

        return $user->nameWithDegrees();
    }
}
