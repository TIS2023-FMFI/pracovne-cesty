<?php

namespace App\Enums;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * The languages of the screens and mails (2B.8). Texts are written in Slovak in the code and translated by
 * lang/en.json. The official documents, their files and what is written to Pritomnost stay Slovak.
 */
enum Language: string
{
    case SLOVAK = 'sk';
    case ENGLISH = 'en';

    /** Remembers the choice of a visitor; somebody signed in has it in the account too. */
    public const COOKIE = 'language';

    /** The account, then the switch, then the browser, then Slovak. */
    public static function of(Request $request): self
    {
        return $request->user()?->language
            ?? self::switchedTo($request)
            ?? self::tryFrom((string) $request->getPreferredLanguage(array_column(self::cases(), 'value')))
            ?? self::SLOVAK;
    }

    /** What the visitor chose by the switch, null when nothing. */
    public static function switchedTo(Request $request): ?self
    {
        $chosen = $request->cookie(self::COOKIE);

        return is_string($chosen) ? self::tryFrom($chosen) : null;
    }

    /**
     * Runs the work in this language, whatever the language of the screen is.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function during(callable $work): mixed
    {
        $before = App::getLocale();
        App::setLocale($this->value);

        try {
            return $work();
        } finally {
            App::setLocale($before);
        }
    }

    /** In the language itself, so that everybody finds their own. */
    public function ownName(): string
    {
        return match ($this) {
            self::SLOVAK => 'Slovenčina',
            self::ENGLISH => 'English',
        };
    }
}
