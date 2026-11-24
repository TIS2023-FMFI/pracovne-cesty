<?php

namespace App\ValueObjects;

use Stringable;

/**
 * An account number as the secretariat copies it into SOFIA: no spaces, capital letters. Its check digits
 * (ISO 13616, mod 97) catch almost every typo, so a mistyped account is refused before a payment goes astray.
 */
final class Iban implements Stringable
{
    private const FORMAT = '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/';

    private const IBAN_START = '/^[A-Z]{2}[0-9]{2}/';

    private const CHECK_MODULUS = 97;

    private const VALID_REMAINDER = 1;

    private function __construct(private readonly string $value)
    {
    }

    /** Spaces of any kind (also the non-breaking ones a copy from a web page brings) are dropped. */
    public static function of(string $typed): self
    {
        return new self(strtoupper(preg_replace('/[\s\x{00A0}]+/u', '', $typed)));
    }

    /** Country letters and two check digits up front: an account that claims to be an IBAN. */
    public function looksLikeIban(): bool
    {
        return preg_match(self::IBAN_START, $this->value) === 1;
    }

    /** For reading on paper: an IBAN in groups of four ("SK31 1200 …"), any other account number as it is. */
    public function grouped(): string
    {
        return $this->looksLikeIban() ? implode(' ', str_split($this->value, 4)) : $this->value;
    }

    public function hasValidCheckDigits(): bool
    {
        if (preg_match(self::FORMAT, $this->value) !== 1) {
            return false;
        }

        return $this->checkRemainder() === self::VALID_REMAINDER;
    }

    /** Country and check digits move to the end, letters become numbers (A = 10 … Z = 35), all taken mod 97. */
    private function checkRemainder(): int
    {
        $rearranged = substr($this->value, 4) . substr($this->value, 0, 4);
        $remainder = 0;
        foreach (str_split($rearranged) as $character) {
            $digits = ctype_digit($character) ? $character : (string) (ord($character) - ord('A') + 10);
            foreach (str_split($digits) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % self::CHECK_MODULUS;
            }
        }

        return $remainder;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
