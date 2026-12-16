<?php

namespace App\Console\Commands;

use App\Accounts\AccountUndo;
use App\Accounts\UndoRefused;
use App\Enums\AccountOperationType;
use App\Models\AccountOperation;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

class UndoAccountOperation extends Command
{
    protected $signature = 'cesty:accounts-undo
                            {operation? : The number the linking or merging command printed}
                            {--all : Everything from the newest, before a return to the former version of the application}
                            {--write : Really take back; without it the command only says what it would do}';

    protected $description = 'Takes back a link or a merge of accounts.';

    public function handle(AccountUndo $undo): int
    {
        $operations = $this->operations();
        if ($operations->isEmpty() && ! $this->option('all')) {
            $this->error('There is no such operation, or it is taken back already.');

            return self::FAILURE;
        }

        $result = self::SUCCESS;
        foreach ($operations as $operation) {
            $what = "operation {$operation->id} ({$operation->type->value}, account {$operation->account_id})";
            if (! $this->option('write')) {
                $this->line("Would take back {$what}.");

                continue;
            }
            try {
                $left = $undo->undo($operation);
            } catch (UndoRefused|QueryException $e) {
                // The others may still be taken back; what is left must be looked at before the rollback
                $this->error("Not taken back: {$what}. ".($e instanceof UndoRefused ? $e->getMessage() : 'The database refused it, see the log.'));
                report($e);
                $result = self::FAILURE;

                continue;
            }
            $this->info("Taken back: {$what}.".($left === [] ? '' : ' Another account has the former '.implode(', ', $left).' now, left as it is.'));
        }

        return $result;
    }

    /** @return Collection<int, AccountOperation> */
    private function operations(): Collection
    {
        return AccountOperation::whereNull('undone_at')
            ->where('type', '!=', AccountOperationType::CLEAR_PLACEHOLDERS)
            ->unless($this->option('all'), fn ($operations) => $operations->whereKey($this->argument('operation')))
            ->orderByDesc('id')->get();
    }
}
