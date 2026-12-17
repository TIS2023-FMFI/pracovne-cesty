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

    /**
     * @return list<string> the columns that could not get their former value
     *
     * @throws UndoRefused
     */
    public function undo(AccountOperation $operation): array
    {
        $newer = AccountOperation::whereNull('undone_at')->where('id', '>', $operation->id)->get()
            ->first(static fn (AccountOperation $other) => array_intersect($other->accounts(), $operation->accounts()) !== []);
        if ($newer !== null) {
            throw new UndoRefused("Operation {$newer->id} changed the same account later, take it back first.");
        }

        return DB::transaction(function () use ($operation) {
            $left = match ($operation->type) {
                AccountOperationType::LINK => $this->linking->undo($operation),
                AccountOperationType::MERGE => $this->takeBackMerge($operation),
                AccountOperationType::CLEAR_PLACEHOLDERS => throw new LogicException('Only the rollback of the migration takes this back.'),
            };
            $operation->update(['undone_at' => now()]);

            return $left;
        });
    }

    private function takeBackMerge(AccountOperation $operation): array
    {
        $this->merge->undo($operation);

        return [];
    }
}
