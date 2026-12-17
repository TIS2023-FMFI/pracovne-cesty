<?php

namespace App\Models;

use App\Enums\AuditAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One recorded change: a new record as a whole, otherwise one column with its value before and after, as stored.
 * Written by RecordsChanges, never changed afterwards.
 */
class AuditEntry extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['auditable_type', 'auditable_id', 'user_id', 'action', 'column_name', 'old_value', 'new_value'];

    protected $casts = ['action' => AuditAction::class];

    /** The record that changed; it may be deleted by now. */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Who made the change; nobody when a command or the login did. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
