<?php

namespace App\Listeners;

use App\Events\TripClosed;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Asks the traveller to come with the receipts and sign the settlement of the closed trip.
 */
class NotifyTravellerOfClosing implements ShouldQueue
{
    use QueuedMail, SendsTripMail;

    public function handle(TripClosed $event): void
    {
        $this->mailTraveller($event->trip,
            ' bola vyúčtovaná.'.PHP_EOL
            .'Prosíme Vás, aby ste sa so všetkými potrebnými dokladmi dostavili na podpísanie vyúčtovania pracovnej cesty.',
            'emails.accounting_sign_request_user', 'Pracovné cesty - vyúčtovanie cesty');
    }
}
