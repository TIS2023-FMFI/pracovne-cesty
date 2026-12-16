<?php

namespace App\Console\Commands;

use App\Accounts\AccountMatch;
use App\Accounts\AccountReview;
use Illuminate\Console\Command;

class ReviewAccounts extends Command
{
    protected $signature = 'cesty:accounts-report {--names : Show the names too; the output then holds personal data}';

    protected $description = 'Lists the accounts that can be linked to Pritomnost and those to look at. Changes nothing.';

    public function handle(AccountReview $review): int
    {
        [$certain, $doubtful] = $review->matches()->partition(static fn (AccountMatch $match) => $match->reason->isCertain());

        $this->info("To be linked by cesty:accounts-link --all: {$certain->count()}");
        $this->showMatches($certain);
        $this->info("To look at: {$doubtful->count()}");
        $this->showMatches($doubtful);

        return self::SUCCESS;
    }

    private function showMatches($matches): void
    {
        $withNames = $this->option('names');

        $this->table(['Account', 'Active', 'Type', 'Number in Pritomnost', 'Active there', 'Reason', ...($withNames ? ['Name here', 'Name in Pritomnost'] : [])],
            $matches->map(static fn (AccountMatch $match) => [
                $match->account->id, $match->account->isActive() ? 'yes' : 'no', strtolower($match->account->user_type->name),
                // Who is disabled there cannot log in here once the account is linked
                $match->person->personal_id, $match->person->isDisabled() ? 'no' : 'yes', $match->reason->value,
                ...($withNames ? [$match->account->fullName(), $match->person->name.' '.$match->person->surname] : []),
            ])->all());
    }
}
