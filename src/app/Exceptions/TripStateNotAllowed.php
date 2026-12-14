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
        return new self('Invalid state for updating.');
    }

    public static function forReport(): self
    {
        return new self('Správu možno podať len pri potvrdenej ceste.');
    }

    public static function forConfirmation(): self
    {
        return new self('Invalid state for confirmation.');
    }

    public static function forCancellation(): self
    {
        return new self('Invalid state for cancellation.');
    }

    public static function forCancellationRequest(): self
    {
        return new self('Invalid state for cancellation request.');
    }

    public static function forClosing(): self
    {
        return new self('Invalid state for closing.');
    }
}
