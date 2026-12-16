<?php

namespace App\ViewModels;

use App\Enums\Permission;
use App\Enums\SppStatus;
use App\Enums\UserStatus;
use App\Models\BusinessTrip;
use App\Models\Contribution;
use App\Models\Country;
use App\Models\SppSymbol;
use App\Models\Transport;
use App\Models\TripPurpose;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;

/**
 * The choices the new-trip form and the trip page offer (View Model), gathered by the controller instead of
 * queried in the templates. The lists are id => label; a trip keeps its own transport and SPP symbols on
 * its page even when nobody may choose them any more.
 */
final class TripFormOptions
{
    /**
     * @param  Collection<int, string>  $countries  most travelled first, Slovakia at the top
     * @param  Collection<int, string>  $transports
     * @param  Collection<int, string>  $purposes
     * @param  Collection<int, string>  $contributions
     * @param  Collection<int, string>  $sppSymbols
     * @param  Models<int, User>  $colleagues  who may travel along: active people but the traveller
     */
    private function __construct(
        public readonly Collection $countries,
        public readonly Collection $transports,
        public readonly Collection $purposes,
        public readonly Collection $contributions,
        public readonly Collection $sppSymbols,
        public readonly Models $colleagues,
    ) {}

    public static function forNewTrip(User $traveller): self
    {
        return new self(
            self::countries(Country::offered()),
            self::named(Transport::offered()->orderBy('id')->get()),
            self::named(TripPurpose::offered()->orderBy('id')->get()),
            Contribution::all()->pluck('name', 'id')->map(static fn (string $name) => __($name)),
            self::sppSymbolLabels(self::activeSppSymbols()),
            self::colleaguesOf($traveller),
        );
    }

    /** The secretariat may choose hidden items too; the traveller the offered ones and those the trip has. */
    public static function forTripSeenBy(BusinessTrip $trip, User $viewer): self
    {
        $choices = static fn (string $model, ?int $chosen) => $viewer->can(Permission::PROCESS_TRIPS)
            ? $model::query()
            : $model::offered()->orWhere('id', $chosen);

        $sppSymbols = self::activeSppSymbols();
        if ($trip->sppSymbol) {
            $sppSymbols = $sppSymbols->orWhere('id', $trip->sppSymbol->id);
        }
        if ($trip->reimbursement) {
            $sppSymbols = $sppSymbols->orWhere('id', $trip->reimbursement->sppSymbol->id);
        }

        return new self(
            self::countries($choices(Country::class, $trip->country_id)),
            self::named($choices(Transport::class, $trip->transport_id)->orderBy('id')->get()),
            self::named($choices(TripPurpose::class, $trip->trip_purpose_id)->orderBy('id')->get()),
            Contribution::all()->pluck('name', 'id')->map(static fn (string $name) => __($name)),
            self::sppSymbolLabels($sppSymbols),
            self::colleaguesOf($trip->user),
        );
    }

    /**
     * Whom a trip may be planned for: the active people, and the chosen one even when deactivated.
     *
     * @return Collection<int, string> id => "surname first name"
     */
    public static function travellers(User $chosen): Collection
    {
        return User::where('status', UserStatus::ACTIVE)->orWhere('id', $chosen->id)
            ->orderBy('last_name')->orderBy('first_name')->get()
            ->mapWithKeys(static fn (User $person) => [$person->id => $person->last_name.' '.$person->first_name]);
    }

    /**
     * @param  Builder<Country>  $countries
     * @return Collection<int, string>
     */
    private static function countries(Builder $countries): Collection
    {
        return self::named(Country::makeSlovakiaFirst(Country::sortedByTripsCount($countries)));
    }

    /**
     * @param  Collection<int, Country|Transport|TripPurpose>  $items
     * @return Collection<int, string> id => name in the language of the screen
     */
    private static function named(Collection $items): Collection
    {
        return collect($items->pluck('local_name', 'id'));
    }

    /** @return Builder<SppSymbol> */
    private static function activeSppSymbols(): Builder
    {
        return SppSymbol::where('status', SppStatus::ACTIVE)->orderBy('spp_symbol', 'ASC');
    }

    /**
     * "symbol - agency, acronym, grantee (degrees)"; the agency and the acronym only when filled in.
     *
     * @param  Builder<SppSymbol>  $symbols
     * @return Collection<int, string>
     */
    private static function sppSymbolLabels(Builder $symbols): Collection
    {
        return $symbols->get()->mapWithKeys(function (SppSymbol $spp) {
            $details = array_filter([$spp->agency, $spp->acronym]);

            $grantee = $spp->granteeUser
                ? $spp->granteeUser->first_name.' '.$spp->granteeUser->last_name
                : __('neznámy');
            if ($spp->granteeUser?->academic_degrees) {
                $grantee .= ' ('.$spp->granteeUser->academic_degrees.')';
            }

            return [$spp->id => $spp->spp_symbol.' - '.(count($details) ? implode(', ', $details).', ' : '').$grantee];
        });
    }

    /** @return Models<int, User> */
    private static function colleaguesOf(User $traveller): Models
    {
        return User::where('status', UserStatus::ACTIVE)->whereKeyNot($traveller->id)
            ->orderBy('last_name')->orderBy('first_name')->get();
    }
}
