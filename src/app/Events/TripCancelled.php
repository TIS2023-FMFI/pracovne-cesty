<?php

namespace App\Events;

use App\Models\BusinessTrip;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The secretariat cancelled the trip.
 */
class TripCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly BusinessTrip $trip) {}
}
