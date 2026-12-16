<?php

namespace App\Models;

use App\Enums\AccountOperationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change of the link between an account and Pritomnost with the values from before it (Memento). Never a password. */
class AccountOperation extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['type', 'account_id', 'details', 'undone_at'];

    protected $casts = [
        'type' => AccountOperationType::class,
        'details' => 'array',
        'undone_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_id');
    }
}
