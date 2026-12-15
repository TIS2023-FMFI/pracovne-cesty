<?php

namespace App\Listeners;

use App\Events\TripUpdated;

/**
 * Tells the secretariat that a trip was edited or its report filed.
 */
class NotifySecretariatOfTripUpdate
{
    use SendsTripMail;

    public function handle(TripUpdated $event): void
    {
        $this->mailSecretariat($event->trip, 'emails.updated_trip_admin', 'Pracovné cesty - upravená cesta');
    }
}
