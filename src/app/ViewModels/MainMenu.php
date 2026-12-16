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
        $links = $user->can(Permission::VIEW_ALL_TRIPS)
            ? [__('Všetky cesty') => route('homepage'), __('Moje cesty') => self::tripsFilteredBy(BusinessTripController::OWN_TRIPS)]
            : [__('Moje cesty') => route('homepage')];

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
        $links = $user->can(Permission::MANAGE_PEOPLE) ? [__('Ľudia') => route('people.index')] : [];
        if ($user->can(Permission::MANAGE_SETTINGS)) {
            $links[__('ŠPP prvky')] = route('spp.manage');
            $links[__('Zoznamy a lehoty')] = route('codebooks.index');
            $links[__('Nastavenia dokumentov')] = route('document-settings.edit');
        }

        return $links;
    }

    private static function tripsFilteredBy(string $filter): string
    {
        return route('homepage', ['filter' => $filter]);
    }
}
