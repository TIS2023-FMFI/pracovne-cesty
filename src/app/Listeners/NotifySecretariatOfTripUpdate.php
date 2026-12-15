<?php

namespace App\Listeners;

use App\Events\TripUpdated;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells the secretariat that a trip was edited or its report filed.
 */
class NotifySecretariatOfTripUpdate implements ShouldQueue
{
    use QueuedMail, SendsTripMail;

    public function handle(TripUpdated $event): void
    {
        $this->mailSecretariat($event->trip, 'emails.updated_trip_admin', 'Pracovné cesty - upravená cesta');
    }
}
