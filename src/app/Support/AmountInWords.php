<?php

namespace App\Support;

/**
 * An amount in euros written out the Slovak way for the payment order ("Tristopäťdesiat €"): the number words
 * are written together as one word, the cents follow with their own noun. Amounts up to 999 999 euros.
 */
final class AmountInWords
{
    private const UNITS = ['nula', 'jeden', 'dva', 'tri', 'štyri', 'päť', 'šesť', 'sedem', 'osem', 'deväť',
        'desať', 'jedenásť', 'dvanásť', 'trinásť', 'štrnásť', 'pätnásť', 'šestnásť', 'sedemnásť', 'osemnásť', 'devätnásť'];

    private const TENS = [2 => 'dvadsať', 'tridsať', 'štyridsať', 'päťdesiat', 'šesťdesiat', 'sedemdesiat', 'osemdesiat', 'deväťdesiat'];

    /** Before "sto" and "tisíc" two is "dve" and one is left out ("sto", "tisíc", but "dvesto", "dvetisíc"). */
    private const MULTIPLIER = [1 => '', 2 => 'dve'];

    private const LARGEST = 999_999;

    public static function of(int $euros, int $cents): string
    {
        $words = self::number($euros).' €';
        if ($cents > 0) {
            $words .= ' a '.self::number($cents).' '.self::centNoun($cents);
        }

        return mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1);
    }

    public static function canWrite(int $euros): bool
    {
        return $euros >= 0 && $euros <= self::LARGEST;
    }

    private static function number(int $n): string
    {
        if ($n < 1000) {
            return self::belowThousand($n, true);
        }
        $thousands = intdiv($n, 1000);
        $rest = $n % 1000;

        return self::multiplied($thousands).'tisíc'.($rest > 0 ? self::belowThousand($rest, false) : '');
    }

    /** Hundreds, tens and units; "nula" only when the whole number is zero. */
    private static function belowThousand(int $n, bool $standsAlone): string
    {
        if ($n === 0) {
            return $standsAlone ? self::UNITS[0] : '';
        }
        $hundreds = intdiv($n, 100);
        $rest = $n % 100;
        $words = $hundreds > 0 ? self::multiplied($hundreds).'sto' : '';
        if ($rest === 0) {
            return $words;
        }
        if ($rest < 20) {
            return $words.self::UNITS[$rest];
        }

        return $words.self::TENS[intdiv($rest, 10)].($rest % 10 > 0 ? self::UNITS[$rest % 10] : '');
    }

    private static function multiplied(int $n): string
    {
        return self::MULTIPLIER[$n] ?? self::belowThousand($n, false);
    }

    private static function centNoun(int $cents): string
    {
        return match (true) {
            $cents === 1 => 'cent',
            $cents >= 2 && $cents <= 4 => 'centy',
            default => 'centov',
        };
    }
}
