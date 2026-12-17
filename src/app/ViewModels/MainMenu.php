<?php

namespace App\ViewModels;

use App\Enums\Permission;
use App\Http\Controllers\BusinessTripController;
use App\Models\User;
use App\Services\AbsenceApproval;

/**
 * The links of the main menu (View Model): the same for everybody, and more by the permissions of the person.
 */
final class MainMenu
{
    public const SETTINGS = 'Nastavenia';

    /** @return array<string, string|array<string, string>> label => address, or a submenu of the same */
    public static function for(User $user): array
    {
        $links = $user->can(Permission::VIEW_ALL_TRIPS) ? [__('Všetky cesty') => route('homepage')] : [];
        // The secretariat looks people up daily, so they are not hidden among the settings
        if ($user->can(Permission::MANAGE_PEOPLE)) {
            $links[__('Ľudia')] = route('people.index');
        }
        $links[__('Moje cesty')] = $user->can(Permission::VIEW_ALL_TRIPS) ? self::tripsFilteredBy(BusinessTripController::OWN_TRIPS) : route('homepage');

        $links[__('Nová cesta')] = route('trip.create');

        if ($user->can(AbsenceApproval::GATE)) {
            $links[__('Neprítomnosti na schválenie')] = route('absences.index');
        }

        $settings = self::settingsFor($user);
        if ($settings !== []) {
            $links[__(self::SETTINGS)] = $settings;
        }

        return $links + [__('Návod') => route('instructions')];
    }

    /** @return array<string, string> label => address */
    private static function settingsFor(User $user): array
    {
        return $user->can(Permission::MANAGE_SETTINGS) ? [
            __('ŠPP prvky') => route('spp.manage'),
            __('Zoznamy a lehoty') => route('codebooks.index'),
            __('Nastavenia dokumentov') => route('document-settings.edit'),
        ] : [];
    }

    private static function tripsFilteredBy(string $filter): string
    {
        return route('homepage', ['filter' => $filter]);
    }
}
