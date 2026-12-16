<?php

namespace App\Enums;

/** How an attempt to log in ended. */
enum LoginOutcome
{
    case LOGGED_IN;
    case REFUSED;
    /** The password in Pritomnost is right, but the account here is not surely the same person's. */
    case NEEDS_LINKING;
    /** The former username and password of an account linked to Pritomnost since. */
    case USE_PRITOMNOST;

    public function message(): string
    {
        return match ($this) {
            self::LOGGED_IN => __('Prihlásenie prebehlo úspešne.'),
            self::REFUSED => __('Zadané meno alebo heslo nie sú správne, alebo je Váš účet deaktivovaný.'),
            self::NEEDS_LINKING => __('Váš účet treba prepojiť s Prítomnosťou, obráťte sa na sekretariát.'),
            self::USE_PRITOMNOST => __('Váš účet je prepojený s Prítomnosťou. Prihláste sa menom a heslom z Prítomnosti.'),
        };
    }
}
