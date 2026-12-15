<?php

namespace App\Listeners;

use App\Events\TripCreated;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells the secretariat about a new trip.
 */
class NotifySecretariatOfNewTrip implements ShouldQueue
{
    use QueuedMail, SendsTripMail;

    public function handle(TripCreated $event): void
    {
        $this->mailSecretariat($event->trip, 'emails.new_trip_admin', 'Pracovné cesty - pridaná nová cesta');
    }
}
