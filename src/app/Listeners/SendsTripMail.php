<?php

namespace App\Listeners;

use App\Mail\MailMessageTexts;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * The two mails about a trip: to every member of the secretariat, and to the traveller; both link to the trip.
 */
trait SendsTripMail
{
    private function mailSecretariat(BusinessTrip $trip, string $template, string $subject): void
    {
        $message = MailMessageTexts::getDefaultMessageTextAdmin($trip);
        foreach (User::getAdminEmails() as $recipient) {
            Mail::to($recipient)->send(new SimpleMail($message, $recipient, $template, $subject, route('trip.edit', $trip)));
        }
    }

    /** The message continues the usual opening "chceme Vás informovať, že Vaša pracovná cesta ...". */
    private function mailTraveller(BusinessTrip $trip, string $continuation, string $template, string $subject): void
    {
        $recipient = $trip->user->email;
        $message = MailMessageTexts::getDefaultMessageTextUser($trip).$continuation;

        Mail::to($recipient)->send(new SimpleMail($message, $recipient, $template, $subject, route('trip.edit', $trip)));
    }
}
