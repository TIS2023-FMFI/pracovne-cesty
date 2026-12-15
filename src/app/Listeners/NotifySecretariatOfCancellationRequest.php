<?php

namespace App\Listeners;

use App\Events\CancellationRequested;

/**
 * Asks the secretariat to cancel the trip.
 */
class NotifySecretariatOfCancellationRequest
{
    use SendsTripMail;

    public function handle(CancellationRequested $event): void
    {
        $this->mailSecretariat($event->trip, 'emails.cancellation_request_admin', 'Pracovné cesty - žiadosť o storno cesty');
    }
}
