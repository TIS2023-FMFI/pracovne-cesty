<?php

namespace App\Listeners;

use App\Events\TripCancelled;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells the traveller that the trip was cancelled.
 */
class NotifyTravellerOfCancellation implements ShouldQueue
{
    use QueuedMail, SendsTripMail;

    public function handle(TripCancelled $event): void
    {
        $this->mailTraveller($event->trip, ' bola stornovaná.', 'emails.cancellation_user', 'Pracovné cesty - stornovaná cesta');
    }
}
