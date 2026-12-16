<?php

namespace App\ViewModels;

use App\Enums\Permission;
use App\Http\Controllers\BusinessTripController;
use App\Models\User;

/**
 * The links of the main menu (View Model): the same for everybody, and more by the permissions of the person.
 */
final class MainMenu
{
    /** @return array<string, string> label => address */
    public static function for(User $user): array
    {
        $links = $user->can(Permission::VIEW_ALL_TRIPS)
            ? ['Všetky cesty' => route('homepage'), 'Moje cesty' => self::tripsFilteredBy(BusinessTripController::OWN_TRIPS)]
            : ['Moje cesty' => route('homepage')];

        $links['Nová cesta'] = route('trip.create');

        if ($user->can(Permission::PROCESS_TRIPS)) {
            $links['Nepotvrdené'] = self::tripsFilteredBy('unconfirmed');
            $links['Nevyúčtované'] = self::tripsFilteredBy('unaccounted');
        }
        if ($user->can(Permission::MANAGE_PEOPLE)) {
            $links['Ľudia'] = route('people.index');
        }
        if ($user->can(Permission::MANAGE_SETTINGS)) {
            $links['ŠPP prvky'] = route('spp.manage');
            $links['Zoznamy a lehoty'] = route('codebooks.index');
            $links['Nastavenia dokumentov'] = route('document-settings.edit');
        }

        return $links + ['Návod' => route('instructions')];
    }

    private static function tripsFilteredBy(string $filter): string
    {
        return route('homepage', ['filter' => $filter]);
    }
}
