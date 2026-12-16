<?php

namespace App\Models;

use App\Enums\AuditAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Records every change of the model in audit_entries (Observer of the model events), in the same transaction as
 * the change itself. A query update or delete (Model::where(...)->update(...)) raises no events and would leave no
 * record: change these models only through an instance.
 *
 * @mixin Model
 */
trait RecordsChanges
{
    /** Times and counts the record keeps itself, and secrets: the history must not become a second place to steal them from. */
    private static array $neverRecorded = ['id', 'created_at', 'updated_at', 'last_login', 'password', 'remember_token', 'trips_count'];

    public static function bootRecordsChanges(): void
    {
        static::created(static fn (self $model) => $model->recordChange(AuditAction::CREATED));

        static::updated(static function (self $model) {
            foreach ($model->recordedColumns($model->getChanges()) as $column => $value) {
                $model->recordChange(AuditAction::CHANGED, $column, $model->getRawOriginal($column), $value);
            }
        });

        static::deleted(static function (self $model) {
            foreach ($model->recordedColumns($model->getRawOriginal()) as $column => $value) {
                if ($value !== null) {
                    $model->recordChange(AuditAction::DELETED, $column, $value);
                }
            }
        });
    }

    public function save(array $options = []): bool
    {
        return $this->getConnection()->transaction(fn () => parent::save($options));
    }

    public function delete(): ?bool
    {
        return $this->getConnection()->transaction(fn () => parent::delete());
    }

    /** @param  array<string, mixed>  $values */
    private function recordedColumns(array $values): array
    {
        return array_diff_key($values, array_flip(self::$neverRecorded));
    }

    private function recordChange(AuditAction $action, ?string $column = null, mixed $old = null, mixed $new = null): void
    {
        AuditEntry::create([
            'auditable_type' => $this->getMorphClass(),
            'auditable_id' => $this->getKey(),
            'user_id' => Auth::id(),
            'action' => $action,
            'column_name' => $column,
            'old_value' => $old,
            'new_value' => $new,
        ]);
    }
}
