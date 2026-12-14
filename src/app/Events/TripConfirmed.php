<?php

namespace App\Events;

use App\Models\BusinessTrip;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The secretariat confirmed the trip and gave it the identifier from SOFIA. When the absences of the traveller
 * were written to Pritomnost, they wait there for approval.
 */
class TripConfirmed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly BusinessTrip $trip, public readonly bool $absencesRecorded) {}
}
