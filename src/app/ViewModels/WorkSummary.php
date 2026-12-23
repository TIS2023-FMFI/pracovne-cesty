<?php

namespace App\ViewModels;

use App\Enums\Permission;
use App\Models\BusinessTrip;
use App\Models\User;

/**
 * The work waiting for the person who processes trips (View Model): how many trips wait for what, each with the
 * address of the list that shows exactly those trips. Empty for everybody else.
 */
final class WorkSummary
{
    /** @return list<array{label: string, count: int, url: string}> */
    public static function for(User $user): array
    {
        if (! $user->can(Permission::PROCESS_TRIPS)) {
            return [];
        }

        return [
            self::queue(__('Čaká na potvrdenie'), 'unconfirmed', BusinessTrip::unconfirmed()->count()),
            self::queue(__('Žiadosti o storno'), 'cancellations', BusinessTrip::withCancellationRequested()->count()),
            self::queue(__('Čaká na vyúčtovanie'), 'unaccounted', BusinessTrip::unaccounted()->count()),
        ];
    }

    /** @return array{label: string, count: int, url: string} */
    private static function queue(string $label, string $filter, int $count): array
    {
        return ['label' => $label, 'count' => $count, 'url' => route('homepage', ['filter' => $filter])];
    }
}
