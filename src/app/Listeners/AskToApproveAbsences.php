<?php

namespace App\Listeners;

use App\Enums\Language;
use App\Events\TripConfirmed;
use App\Jobs\DeliverMail;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\PritomnostUser;
use App\Support\SlovakDate;

/**
 * The absences of a confirmed trip wait in Pritomnost for approval: the approver is asked, as Pritomnost itself
 * asks for its own absences (the same mail as Aplikácia/class/day.php there). Without written absences nothing is asked.
 * Always in Slovak, like that mail.
 */
class AskToApproveAbsences
{
    private const TEMPLATE = 'emails.synced_trip_request_admin';

    public function handle(TripConfirmed $event): void
    {
        if (! $event->absencesRecorded) {
            return;
        }

        $trip = $event->trip;
        $message = Language::SLOVAK->during(fn () => $this->requestText($trip));
        $subject = 'Žiadosť o schválenie neprítomnosti ('.SlovakDate::date($trip->datetime_start).')';

        foreach (PritomnostUser::absenceApprovers() as $approver) {
            DeliverMail::dispatch((new SimpleMail($message, $approver->email, self::TEMPLATE, $subject))->locale(Language::SLOVAK->value));
        }
    }

    private function requestText(BusinessTrip $trip): string
    {
        return 'Nová žiadosť na schválenie '.PHP_EOL
            .'Meno: '.$trip->user->pritomnostUser->name.' '.$trip->user->pritomnostUser->surname.PHP_EOL
            .'Typ neprítomnosti: '.$trip->type->label().' pracovná cesta'.PHP_EOL
            .'Dátum: '.SlovakDate::date($trip->datetime_start).PHP_EOL
            .'Pre schválenie žiadosti pokračujte do systému Prítomnosť na Pracovisku.';
    }
}
