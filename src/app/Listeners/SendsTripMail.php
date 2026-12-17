<?php

namespace App\Listeners;

use App\Jobs\DeliverMail;
use App\Mail\MailMessageTexts;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Closure;

/**
 * The two mails about a trip: to the secretariat (but for the traveller, who may be one of them), and to the traveller;
 * both link to the trip and are written in the language of the recipient. The texts come in Slovak and are translated here.
 */
trait SendsTripMail
{
    private function mailSecretariat(BusinessTrip $trip, string $template, string $subject): void
    {
        foreach (User::secretariat()->whereKeyNot($trip->user_id)->get() as $recipient) {
            $this->mail($recipient, $trip, $template, $subject, static fn () => MailMessageTexts::getDefaultMessageTextAdmin($trip));
        }
    }

    /** @param  list<string>  $sentences  the first one continues "Vaša pracovná cesta ...", each starts a new line */
    private function mailTraveller(BusinessTrip $trip, array $sentences, string $template, string $subject): void
    {
        $this->mail($trip->user, $trip, $template, $subject,
            static fn () => MailMessageTexts::aboutTrip($trip, implode(PHP_EOL, array_map(__(...), $sentences))));
    }

    /** @param  Closure(): string  $message */
    private function mail(User $recipient, BusinessTrip $trip, string $template, string $subject, Closure $message): void
    {
        $recipient->mailLanguage()->during(static fn () => DeliverMail::dispatch(
            SimpleMail::inCurrentLanguage($message(), $recipient->email, $template, __($subject), route('trip.edit', $trip))
        ));
    }
}
