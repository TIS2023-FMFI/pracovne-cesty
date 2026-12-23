<?php

namespace App\Listeners;

use App\Events\TripCancelled;

/**
 * Tells the traveller that the trip was cancelled.
 */
class NotifyTravellerOfCancellation
{
    use SendsTripMail;

    public function handle(TripCancelled $event): void
    {
        $this->mailTraveller($event->trip, ['bola stornovaná.'], 'emails.cancellation_user', 'Pracovné cesty - stornovaná cesta');
    }
}
