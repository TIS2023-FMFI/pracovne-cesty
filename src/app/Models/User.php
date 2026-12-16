<?php

namespace App\Models;

use App\Casts\NormalizedIban;
use App\Enums\AuditAction;
use App\Enums\Language;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\UserType;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements HasLocalePreference
{
    use CanResetPassword, HasFactory, HasRoles, Notifiable, RecordsChanges;

    protected $connection = 'cesty';

    protected $table = 'users';

    private const ROLES_IN_HISTORY = 'roles';

    protected $hidden = ['password'];

    protected $casts = [
        'user_type' => UserType::class,
        'status' => UserStatus::class,
        'last_login' => 'datetime',
        'language' => Language::class,
        'iban' => NormalizedIban::class,
    ];

    // Mass assignable attributes
    protected $fillable = [
        'first_name', 'last_name', 'academic_degrees', 'academic_degrees_after',
        'personal_id', 'department', 'address',
        'email', 'username', 'password', 'status', 'user_type',
        'language', 'iban', 'spp_user_type', 'personal_id_dochadzka',
    ];

    /**
     * Get the business trips associated with the user
     */
    public function businessTrips(): HasMany
    {
        return $this->hasMany(BusinessTrip::class, 'user_id');
    }

    /** What their new trips start with; nothing until they set it in the profile. */
    public function tripPreferences(): HasOne
    {
        return $this->hasOne(TripPreferences::class);
    }

    /** The person in Pritomnost with the same personal number: the only link between the two systems; none for people who are not there. */
    public function pritomnostUser(): HasOne
    {
        return $this->hasOne(PritomnostUser::class, 'personal_id', 'personal_id');
    }

    /** The hash that decides about the login: a new password in Pritomnost ends sessions and remembered logins like one changed here. */
    public function getAuthPassword(): string
    {
        return $this->pritomnostUser->password ?? $this->password;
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

    /**
     * Gives the account exactly these roles, and records it like any other change of the person.
     *
     * @param  Collection<int, Role>  $roles
     */
    public function changeRoles(Collection $roles): void
    {
        $this->getConnection()->transaction(function () use ($roles) {
            $before = $this->namesOfRoles();
            $this->syncRoles($roles->all());
            if ($before !== $this->namesOfRoles()) {
                $this->recordChange(AuditAction::CHANGED, self::ROLES_IN_HISTORY, $before, $this->namesOfRoles());
            }
        });
    }

    private function namesOfRoles(): string
    {
        return $this->accessRoles()->map(static fn (Role $role) => $role->value)->sort()->join(', ');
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

    public function activate(): void
    {
        $this->update(['status' => UserStatus::ACTIVE]);
    }

    public function deactivate(): void
    {
        $this->update(['status' => UserStatus::INACTIVE]);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::ACTIVE;
    }

    public static function getFullNameOfUserWithID($id): string
    {
        $user = self::where('id', $id)->first();
        if ($user == null) {
            return '';
        }

        return $user->nameWithDegrees();
    }

    /** The language of the mails: Slovak for who has never chosen, because the browser of a recipient is not known. */
    public function mailLanguage(): Language
    {
        return $this->language ?? Language::SLOVAK;
    }

    public function preferredLocale(): string
    {
        return $this->mailLanguage()->value;
    }
}
