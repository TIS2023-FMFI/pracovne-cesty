<?php

namespace App\Mail;

use App\Models\BusinessTrip;
use App\Support\SlovakDate;

/** The sentences the mails about a trip share, in the language set when they are asked for. */
class MailMessageTexts
{
    private const NO_IDENTIFIER = '0000';

    public static function getDefaultMessageTextAdmin(BusinessTrip $trip): string
    {
        return implode(PHP_EOL, [
            __('ID pracovnej cesty').': '.($trip->sofia_id ?? self::NO_IDENTIFIER),
            __('Meno a priezvisko cestujúceho').': '.$trip->user->fullName(),
            __('naplánovaná na').': '.SlovakDate::dateTime($trip->datetime_start),
            __('s miestom konania').': '.$trip->place,
        ]);
    }

    /** @param  string  $sentence  what happened to the trip, e.g. "bola stornovaná." */
    public static function aboutTrip(BusinessTrip $trip, string $sentence): string
    {
        return __('chceme Vás informovať, že Vaša pracovná cesta s ID :id naplánovaná na :start s miestom konania :place', [
            'id' => $trip->sofia_id ?? self::NO_IDENTIFIER,
            'start' => SlovakDate::dateTime($trip->datetime_start),
            'place' => $trip->place,
        ]).' '.$sentence;
    }
}
