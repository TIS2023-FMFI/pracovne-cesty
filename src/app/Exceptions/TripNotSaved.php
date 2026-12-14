<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Saving a trip failed and nothing of it was kept; the cause is already logged.
 */
class TripNotSaved extends RuntimeException
{
    public function __construct(Throwable $cause)
    {
        parent::__construct('The trip was not saved.', previous: $cause);
    }
}
