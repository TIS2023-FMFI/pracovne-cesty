<?php

namespace App\ValueObjects;

use App\Support\AmountInWords;

/**
 * An amount in euros as typed (Value Object): the conference fee and the expenses of the report. The usual ways
 * of writing it ("150", "150,50", "150.5", "150,-", "12 €", "EUR 1 250") are understood and kept as "150" or
 * "150,50" since QA 13. 12.; anything else ("USD 400" for a fee abroad, an amount saved before the check) still
 * prints exactly as typed.
 */
final class EuroAmount
{
    /** Up to nine digits of euros: a longer number is surely a typo, printed as typed rather than miscounted. */
    private const PLAIN = '/^(\d{1,9})(?:[.,](\d{1,2}))?$/';

    /**
     * A space only between groups of three digits ("1 250"), also the non-breaking and thin ones a copied amount
     * brings along; "150 50" is a typo, not 15050.
     */
    private const THOUSANDS = '/^\d{1,3}(?:[ \x{00A0}\x{2009}\x{202F}]\d{3})+(?=$|[.,])/u';

    private const SPACES = '/[ \x{00A0}\x{2009}\x{202F}]/u';

    /** A currency mark in front ("EUR 350"), or at the end with the accountants' ",-" for whole euros. */
    private const DECORATION = '/^(?:€|eur)\s*|(?:,-+|\.-+)?\s*(?:€|eur)?$/iu';

    private function __construct(private readonly string $typed, private readonly ?int $euros, private readonly int $cents)
    {
    }

    /** The amount the documents print: understood when possible, otherwise exactly as typed. */
    public static function of(string $typed): self
    {
        return self::parse($typed) ?? new self($typed, null, 0);
    }

    /** The amount when it is written in one of the usual ways, null otherwise. */
    public static function parse(string $typed): ?self
    {
        $bare = trim((string) preg_replace(self::DECORATION, '', trim($typed)));
        $bare = (string) preg_replace_callback(self::THOUSANDS, static fn (array $group) => preg_replace(self::SPACES, '', $group[0]), $bare);
        if (preg_match(self::PLAIN, $bare, $parts) !== 1) {
            return null;
        }

        return new self($typed, (int) $parts[1], (int) str_pad($parts[2] ?? '', 2, '0'));
    }

    /** The one form an understood amount is kept in: "150", or "150,50" with cents. */
    public function canonical(): string
    {
        return $this->cents === 0 ? (string) $this->euros : "{$this->euros},{$this->formattedCents()}";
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
        return $this->euros === null ? $this->typed : $this->canonical();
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
