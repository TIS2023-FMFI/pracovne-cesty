<?php

namespace App\Console\Commands;

use App\Accounts\AccountMerge;
use App\Models\User;
use Illuminate\Console\Command;

class MergeAccounts extends Command
{
    protected $signature = 'cesty:accounts-merge
                            {old : The id of the account to deactivate}
                            {new : The id of the account that gets its trips}
                            {--write : Really merge; without it the command only says what it would do}';

    protected $description = 'Gives the trips and SPP symbols of one account to another one of the same person and deactivates the first.';

    public function handle(AccountMerge $merge): int
    {
        $old = User::find($this->argument('old'));
        $new = User::find($this->argument('new'));
        if ($old === null || $new === null || $old->is($new)) {
            $this->error('Give the ids of two different accounts.');

            return self::FAILURE;
        }
        if ($old->pritomnostUser !== null && $new->pritomnostUser === null) {
            $this->error('Only the old account is linked to Pritomnost. Swap the accounts or link the new one first.');

            return self::FAILURE;
        }
        if (! $new->isActive() || $new->pritomnostUser?->isDisabled()) {
            $this->error('Nobody can log in to the new account: it is deactivated, or its person is disabled in Pritomnost.');

            return self::FAILURE;
        }
        if ($old->accessRoles()->isNotEmpty() || $old->tripPreferences !== null) {
            $this->warn("The roles and the trip defaults of account {$old->id} are not moved, set them by hand.");
        }
        if (! $this->option('write')) {
            $this->line("Account {$new->id} would get {$old->businessTrips()->count()} trips of account {$old->id}, which would be deactivated.");

            return self::SUCCESS;
        }
        $operation = $merge->merge($old, $new);
        $this->info("Account {$old->id} is merged into {$new->id} (operation {$operation->id}).");

        return self::SUCCESS;
    }
}
