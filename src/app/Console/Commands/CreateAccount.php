<?php

namespace App\Console\Commands;

use App\Accounts\AccountLinking;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Console\Command;

/** For somebody whose namesake has an account here: their first login creates none, because it could be a second one. */
class CreateAccount extends Command
{
    protected $signature = 'cesty:accounts-create
                            {number : The personal number in Pritomnost}
                            {--write : Really create; without it the command only says what it would do}';

    protected $description = 'Creates the account of a person in Pritomnost whose login asks for linking although they have no account here.';

    public function handle(AccountLinking $linking): int
    {
        $person = PritomnostUser::where('personal_id', $this->argument('number'))->first();
        if ($person === null || User::where('personal_id', $person->personal_id)->exists()) {
            $this->error('Give a number somebody in Pritomnost has and no account is linked to.');

            return self::FAILURE;
        }
        if (! $this->option('write')) {
            $this->line("An account of {$person->personal_id} would be created.");

            return self::SUCCESS;
        }

        $account = $linking->createFor($person);
        if ($account === null) {
            $this->error('Another account has the same username or e-mail.');

            return self::FAILURE;
        }
        $this->info("Account {$account->id} of {$person->personal_id} is created.");

        return self::SUCCESS;
    }
}
