<?php

namespace App\Exceptions;

use DomainException;

/**
 * The trip is in a state that does not allow the requested change (see TripState::canBecome). The exception handler
 * shows the message as the error of the form field `state`.
 */
class TripStateNotAllowed extends DomainException
{
    public const FIELD = 'state';

    public static function forUpdate(): self
    {
        return new self(__('V tomto stave už cestu nie je možné upraviť.'));
    }

    public static function forReport(): self
    {
        return new self(__('Správu možno podať len pri potvrdenej ceste.'));
    }

    public static function forConfirmation(): self
    {
        return new self(__('Potvrdiť možno len novú cestu.'));
    }

    public static function forCancellation(): self
    {
        return new self(__('Stornovať možno len cestu, ku ktorej ešte nebola podaná správa.'));
    }

    public static function forCancellationRequest(): self
    {
        return new self(__('O storno možno požiadať len pri novej alebo potvrdenej ceste.'));
    }

    public static function forClosing(): self
    {
        return new self(__('Ako spracovanú možno označiť len ukončenú cestu.'));
    }

    /** Somebody else changed the state after this action was decided on. */
    public static function changedMeanwhile(): self
    {
        return new self(__('Stav cesty sa medzitým zmenil. Skontrolujte ju a akciu zopakujte, ak je stále potrebná.'));
    }
}
