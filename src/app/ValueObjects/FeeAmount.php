<?php

namespace App\ValueObjects;

use App\Support\AmountInWords;

/**
 * The conference fee as the traveller typed it. "350" or "350,50" (also with a dot) is an amount in euros the
 * documents write the accountants' way; anything else ("USD 400", a note) is printed exactly as typed.
 */
final class FeeAmount
{
    /** Up to nine digits of euros: a longer number is surely a typo, printed as typed rather than miscounted. */
    private const PLAIN = '/^(\d{1,9})(?:[.,](\d{1,2}))?$/';

    private function __construct(private readonly string $typed, private readonly ?int $euros, private readonly int $cents)
    {
    }

    public static function of(string $typed): self
    {
        if (preg_match(self::PLAIN, trim($typed), $parts) !== 1) {
            return new self($typed, null, 0);
        }

        return new self($typed, (int) $parts[1], (int) str_pad($parts[2] ?? '', 2, '0'));
    }

    /** Control sheet: "=350,-€" for whole euros, "=350,50 €" with cents. */
    public function forControlSheet(): string
    {
        if ($this->euros === null) {
            return $this->typed;
        }

        return $this->cents === 0 ? "={$this->euros},-€" : "={$this->euros},{$this->formattedCents()} €";
    }

    /** Payment order: "350" or "350,50". */
    public function forPaymentOrder(): string
    {
        if ($this->euros === null) {
            return $this->typed;
        }

        return $this->cents === 0 ? (string) $this->euros : "{$this->euros},{$this->formattedCents()}";
    }

    /** Written out ("Tristopäťdesiat €"), empty when the amount is not plain euros or too large to write. */
    public function inWords(): string
    {
        return $this->euros !== null && AmountInWords::canWrite($this->euros) ? AmountInWords::of($this->euros, $this->cents) : '';
    }

    private function formattedCents(): string
    {
        return str_pad((string) $this->cents, 2, '0', STR_PAD_LEFT);
    }
}
