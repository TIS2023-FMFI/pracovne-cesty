<?php

namespace App\Models;

use App\Enums\AccountOperationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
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

    /** @return Collection<int, int> ids of the accounts whose trips a merge still in force gave to another account */
    public static function mergedAwayAccountIds(): Collection
    {
        return self::where('type', AccountOperationType::MERGE)->whereNull('undone_at')->get()
            ->map(static fn (self $merge) => $merge->details['old_account']);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_id');
    }

    /** @return list<int> ids of the accounts it changed */
    public function accounts(): array
    {
        return array_values(array_filter([$this->account_id, $this->details['old_account'] ?? null]));
    }
}
