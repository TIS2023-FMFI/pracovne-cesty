<?php

namespace App\Accounts;

use App\Enums\AccountOperationType;
use App\Models\AccountOperation;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Takes one link or merge back. */
final readonly class AccountUndo
{
    public function __construct(private AccountLinking $linking, private AccountMerge $merge) {}

    public function undo(AccountOperation $operation): void
    {
        DB::transaction(function () use ($operation) {
            match ($operation->type) {
                AccountOperationType::LINK => $this->linking->undo($operation),
                AccountOperationType::MERGE => $this->merge->undo($operation),
                AccountOperationType::CLEAR_PLACEHOLDERS => throw new LogicException('Only the rollback of the migration takes this back.'),
            };
            $operation->update(['undone_at' => now()]);
        });
    }
}
