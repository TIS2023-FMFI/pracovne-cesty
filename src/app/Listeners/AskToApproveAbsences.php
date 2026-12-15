<?php

namespace App\Listeners;

use App\Events\TripConfirmed;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Support\SlovakDate;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/**
 * The absences of a confirmed trip wait in Pritomnost for approval: the approver is asked, as Pritomnost itself
 * asks for its own absences (the same mail as Aplikácia/class/day.php there). Without written absences nothing is asked.
 */
class AskToApproveAbsences implements ShouldQueue
{
    use QueuedMail;

    private const TEMPLATE = 'emails.synced_trip_request_admin';

    public function handle(TripConfirmed $event): void
    {
        if (! $event->absencesRecorded) {
            return;
        }

        $trip = $event->trip;
        $message = $this->requestText($trip);
        $subject = 'Žiadosť o schválenie neprítomnosti ('.SlovakDate::date($trip->datetime_start).')';

        foreach (PritomnostUser::absenceApprovers() as $approver) {
            Mail::to($approver->email)->send(new SimpleMail($message, $approver->email, self::TEMPLATE, $subject));
        }
    }

    private function requestText(BusinessTrip $trip): string
    {
        return 'Nová žiadosť na schválenie '.PHP_EOL
            .'Meno: '.$trip->user->pritomnostUser->name.' '.$trip->user->pritomnostUser->surname.PHP_EOL
            .'Typ neprítomnosti: '.$trip->type->inSlovak().' pracovná cesta'.PHP_EOL
            .'Dátum: '.SlovakDate::date($trip->datetime_start).PHP_EOL
            .'Pre schválenie žiadosti pokračujte do systému Prítomnosť na Pracovisku.';
    }
}
