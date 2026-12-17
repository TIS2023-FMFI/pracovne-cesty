<?php

namespace App\Models;

use App\Enums\PritomnostUserStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PritomnostUser extends Model
{
    use HasFactory;

    protected $connection = 'dochadzka';

    protected $table = 'users';

    public $timestamps = false;

    protected $hidden = ['password'];

    protected $casts = [
        'personal_id' => 'string',
        'status' => PritomnostUserStatus::class,
        'last_login' => 'datetime',
    ];

    /**
     * Get the absences associated with the user
     */
    public function absences(): HasMany
    {
        return $this->hasMany(PritomnostAbsence::class, 'user_id');
    }

    /**
     * Get the user with the same personal ID in the DB for Cesty
     */
    public function cestyUser(): HasOne
    {
        return $this->hasOne(User::class, 'personal_id', 'personal_id');
    }

    public function isDisabled(): bool
    {
        return $this->status === PritomnostUserStatus::DISABLED;
    }

    /** Whether the e-mail is of somebody who logs in with Pritomnost and so needs no invitation. */
    public static function withEmailLogsIn(string $email): bool
    {
        return self::where('email', $email)->where('status', '!=', PritomnostUserStatus::DISABLED)->exists();
    }

    /** Who is asked to approve the absences of a confirmed trip: the person set in the document settings. */
    public static function absenceApprovers(): Collection
    {
        $personalId = Staff::absenceApproverPersonalId();

        return $personalId === null ? new Collection : self::where('personal_id', $personalId)->get();
    }
}
