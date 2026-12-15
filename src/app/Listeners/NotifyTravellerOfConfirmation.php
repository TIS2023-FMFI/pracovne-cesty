<?php

namespace App\Listeners;

use App\Events\TripConfirmed;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Asks the traveller to come and sign the travel order of the confirmed trip.
 */
class NotifyTravellerOfConfirmation implements ShouldQueue
{
    use QueuedMail, SendsTripMail;

    public function handle(TripConfirmed $event): void
    {
        $this->mailTraveller($event->trip,
            ' bola spracovaná a bol jej pridelený identifikátor.'.PHP_EOL
            .'Prosíme Vás, aby ste sa dostavili na podpísanie cestovného príkazu.',
            'emails.sign_request_user', 'Pracovné cesty - potvrdená cesta');
    }
}
