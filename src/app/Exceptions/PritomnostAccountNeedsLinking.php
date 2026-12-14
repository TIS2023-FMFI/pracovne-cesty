<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A Pritomnost user without an account in Cesty would get a new one, but the e-mail already belongs to
 * another account (typically one created from an invitation). The two must be linked by the secretariat.
 */
class PritomnostAccountNeedsLinking extends RuntimeException
{
    public function __construct(string $pritomnostPersonalId, int $existingAccountId)
    {
        parent::__construct("Pritomnost user {$pritomnostPersonalId} was not given an account: "
            . "its e-mail belongs to account {$existingAccountId}, which needs linking.");
    }
}
