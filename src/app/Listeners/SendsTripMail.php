<?php

namespace App\Listeners;

use App\Jobs\DeliverMail;
use App\Mail\MailMessageTexts;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;

/**
 * The two mails about a trip: to the secretariat (but for the traveller, who may be one of them), and to the traveller; both link to the trip.
 */
trait SendsTripMail
{
    private function mailSecretariat(BusinessTrip $trip, string $template, string $subject): void
    {
        $message = MailMessageTexts::getDefaultMessageTextAdmin($trip);
        foreach (User::secretariat()->whereKeyNot($trip->user_id)->pluck('email') as $recipient) {
            DeliverMail::dispatch(new SimpleMail($message, $recipient, $template, $subject, route('trip.edit', $trip)));
        }
    }

    /** The message continues the usual opening "chceme Vás informovať, že Vaša pracovná cesta ...". */
    private function mailTraveller(BusinessTrip $trip, string $continuation, string $template, string $subject): void
    {
        $recipient = $trip->user->email;
        $message = MailMessageTexts::getDefaultMessageTextUser($trip).$continuation;

        DeliverMail::dispatch(new SimpleMail($message, $recipient, $template, $subject, route('trip.edit', $trip)));
    }
}
