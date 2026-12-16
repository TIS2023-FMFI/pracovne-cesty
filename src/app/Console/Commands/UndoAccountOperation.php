<?php

namespace App\Console\Commands;

use App\Accounts\AccountUndo;
use App\Enums\AccountOperationType;
use App\Models\AccountOperation;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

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

        foreach ($operations as $operation) {
            $what = "operation {$operation->id} ({$operation->type->value}, account {$operation->account_id})";
            if (! $this->option('write')) {
                $this->line("Would take back {$what}.");

                continue;
            }
            $undo->undo($operation);
            $this->info("Taken back: {$what}.");
        }

        return self::SUCCESS;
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
