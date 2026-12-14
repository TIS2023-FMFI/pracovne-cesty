<?php

namespace App\Events;

use App\Models\BusinessTrip;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A traveller or the secretariat planned a new trip.
 */
class TripCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly BusinessTrip $trip) {}
}
