<?php

namespace App\Enums;

use App\Models\Country;
use App\Models\Transport;
use App\Models\TripPurpose;
use Illuminate\Database\Eloquent\Builder;

/** The lists of choices in the trip form that the secretariat keeps (2B.5). They differ only in the model and the title. */
enum Codebook: string
{
    case TRANSPORTS = 'transports';
    case PURPOSES = 'purposes';
    case COUNTRIES = 'countries';

    /** @return class-string<Transport|TripPurpose|Country> */
    public function model(): string
    {
        return match ($this) {
            self::TRANSPORTS => Transport::class,
            self::PURPOSES => TripPurpose::class,
            self::COUNTRIES => Country::class,
        };
    }

    public function items(): Builder
    {
        return $this->model()::query();
    }

    public function label(): string
    {
        return match ($this) {
            self::TRANSPORTS => __('Dopravné prostriedky'),
            self::PURPOSES => __('Účely cesty'),
            self::COUNTRIES => __('Štáty'),
        };
    }

    /** The length of the column with the name. */
    public function nameMaxLength(): int
    {
        return match ($this) {
            self::TRANSPORTS, self::PURPOSES => 50,
            self::COUNTRIES => 100,
        };
    }
}
