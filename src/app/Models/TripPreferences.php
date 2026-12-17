<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a person wants prefilled in the form of their new trip. Only a help while filling in: the trip keeps
 * what the form sent, so a later change of the preferences changes no trip.
 */
class TripPreferences extends Model
{
    public const USUAL_TIME_START = '08:00';

    public const USUAL_TIME_END = '18:00';

    protected $fillable = ['place_start', 'place_end', 'time_start', 'time_end', 'transport_id', 'spp_symbol_id'];
}
