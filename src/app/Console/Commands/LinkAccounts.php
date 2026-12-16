<?php

namespace App\Console\Commands;

use App\Accounts\AccountLinking;
use App\Accounts\AccountMatch;
use App\Accounts\AccountReview;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Console\Command;

class LinkAccounts extends Command
{
    protected $signature = 'cesty:accounts-link
                            {account? : The id of the account}
                            {number? : The personal number in Pritomnost}
                            {--all : Link every account the report calls certain}
                            {--write : Really link; without it the command only says what it would do}';

    protected $description = 'Links an account, or all certain ones, to the person in Pritomnost.';

    public function handle(AccountReview $review, AccountLinking $linking): int
    {
        if ($this->option('all')) {
            $review->matches()->filter(static fn (AccountMatch $match) => $match->reason->isCertain())
                ->each(fn (AccountMatch $match) => $this->link($linking, $match->account, $match->person));

            return self::SUCCESS;
        }

        $account = User::find($this->argument('account'));
        $person = PritomnostUser::where('personal_id', $this->argument('number'))->first();
        if ($account === null || $person === null) {
            $this->error('Give the id of an account and a number somebody in Pritomnost has, or --all.');

            return self::FAILURE;
        }
        if (User::where('personal_id', $person->personal_id)->exists()) {
            $this->error('An account is linked to this number already.');

            return self::FAILURE;
        }
        $this->link($linking, $account, $person);

        return self::SUCCESS;
    }

    private function link(AccountLinking $linking, User $account, PritomnostUser $person): void
    {
        if (! $this->option('write')) {
            $this->line("Account {$account->id} would be linked to {$person->personal_id}.");

            return;
        }
        $operation = $linking->link($account, $person);
        $this->info("Account {$account->id} is linked to {$person->personal_id} (operation {$operation->id}).");
    }
}
