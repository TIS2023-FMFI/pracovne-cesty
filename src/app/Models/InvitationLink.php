<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvitationLink extends Model
{
    use HasFactory;

    protected $fillable = ['email', 'token', 'expires_at', 'used'];

    protected $casts = [
        'expires_at' => 'datetime',
        'used' => 'boolean',
    ];

    /**
     * Find the invitation a token belongs to, provided it can still be used:
     * it exists, nobody has registered with it and it has not expired.
     *
     * @param mixed $token Whatever arrived in the request
     * @return self|null
     */
    public static function findValid(mixed $token): ?self
    {
        if (!is_string($token)) {
            return null;
        }

        $link = self::where('token', $token)->first();

        return $link && !$link->used && Carbon::now() < $link->expires_at ? $link : null;
    }
}
