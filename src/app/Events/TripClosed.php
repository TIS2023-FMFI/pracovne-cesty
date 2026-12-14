<?php

namespace App\Events;

use App\Models\BusinessTrip;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The secretariat closed the trip as processed; nothing more can change.
 */
class TripClosed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly BusinessTrip $trip) {}
}
