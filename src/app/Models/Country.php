<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Country extends Model
{
    use CodebookItem;

    /** Trips here are domestic, found by this name; a trip anywhere else is foreign. */
    public const HOME = 'Slovensko';

    public $timestamps = false;

    /**
     * Get the business trips associated with the country
     */
    public function businessTrips(): HasMany
    {
        return $this->hasMany(BusinessTrip::class, 'country_id');
    }

    public function isFixed(): bool
    {
        return $this->getOriginal('name') === self::HOME;
    }

    public static function getIdOf(string $country): int
    {
        return self::where('name', $country)->first()->id;
    }

    /** @param  Builder<self>  $countries */
    public static function sortedByTripsCount(Builder $countries): Collection
    {
        // Countries with as many trips keep their usual order, the same on every page load
        return $countries->orderBy('trips_count', 'desc')->orderBy('id')->get();
    }

    public static function makeSlovakiaFirst($countries): Collection
    {
        $slovakia = collect([$countries->where('name', self::HOME)->first()]);
        $otherCountries = $countries->filter(fn ($country) => ! $country->isFixed());

        return $slovakia->concat($otherCountries);
    }

    public function incrementTripsCount(): bool
    {
        return $this->increment('trips_count');
    }

    public function decrementTripsCount(): bool
    {
        if ($this->trips_count === 0) {
            return false;
        }

        return $this->decrement('trips_count');
    }
}
