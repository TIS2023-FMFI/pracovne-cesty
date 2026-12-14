<?php

namespace App\Support;

use DateTimeInterface;

/**
 * The one place that decides how a date or time is shown to people: "3. 12. 2026", "08:05", "3. 12. 2026 08:05".
 * Official documents (LaTeX forms) keep their own format and do not use it.
 */
final class SlovakDate
{
    private const DATE = 'j. n. Y';

    private const TIME = 'H:i';

    public static function date(?DateTimeInterface $moment): string
    {
        return self::format($moment, self::DATE);
    }

    public static function time(?DateTimeInterface $moment): string
    {
        return self::format($moment, self::TIME);
    }

    public static function dateTime(?DateTimeInterface $moment): string
    {
        return self::format($moment, self::DATE.' '.self::TIME);
    }

    private static function format(?DateTimeInterface $moment, string $format): string
    {
        return $moment?->format($format) ?? '';
    }
}
