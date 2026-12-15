<?php

namespace App\Listeners;

use App\Events\TripCreated;

/**
 * Tells the secretariat about a new trip.
 */
class NotifySecretariatOfNewTrip
{
    use SendsTripMail;

    public function handle(TripCreated $event): void
    {
        $this->mailSecretariat($event->trip, 'emails.new_trip_admin', 'Pracovné cesty - pridaná nová cesta');
    }
}
