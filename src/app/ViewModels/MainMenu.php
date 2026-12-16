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
    public const SETTINGS = 'Nastavenia';

    /** @return array<string, string|array<string, string>> label => address, or a submenu of the same */
    public static function for(User $user): array
    {
        $links = $user->can(Permission::VIEW_ALL_TRIPS)
            ? ['Všetky cesty' => route('homepage'), 'Moje cesty' => self::tripsFilteredBy(BusinessTripController::OWN_TRIPS)]
            : ['Moje cesty' => route('homepage')];

        $links['Nová cesta'] = route('trip.create');

        $settings = self::settingsFor($user);
        if ($settings !== []) {
            $links[self::SETTINGS] = $settings;
        }

        return $links + ['Návod' => route('instructions')];
    }

    /** @return array<string, string> label => address */
    private static function settingsFor(User $user): array
    {
        $links = $user->can(Permission::MANAGE_PEOPLE) ? ['Ľudia' => route('people.index')] : [];
        if ($user->can(Permission::MANAGE_SETTINGS)) {
            $links['ŠPP prvky'] = route('spp.manage');
            $links['Zoznamy a lehoty'] = route('codebooks.index');
            $links['Nastavenia dokumentov'] = route('document-settings.edit');
        }

        return $links;
    }

    private static function tripsFilteredBy(string $filter): string
    {
        return route('homepage', ['filter' => $filter]);
    }
}
