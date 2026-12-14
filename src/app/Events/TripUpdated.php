<?php

namespace App\Events;

use App\Models\BusinessTrip;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The trip was edited, corrected, or its report was filed.
 */
class TripUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly BusinessTrip $trip) {}
}
