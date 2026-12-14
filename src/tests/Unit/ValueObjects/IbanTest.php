<?php

namespace Tests\Unit\ValueObjects;

use App\ValueObjects\Iban;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IbanTest extends TestCase
{
    private const VALID_SK = 'SK3112000000198742637541';

    public function test_spaces_are_dropped_and_letters_are_capitals(): void
    {
        $this->assertSame(self::VALID_SK, (string) Iban::of(" sk31 1200\u{00A0}0000 1987\t4263 7541 "));
    }

    public function test_an_empty_account_stays_empty(): void
    {
        $this->assertSame('', (string) Iban::of(''));
    }

    public function test_it_tells_whether_an_account_is_written_as_an_iban(): void
    {
        $this->assertTrue(Iban::of('SK31 1200 0000 1987 4263 7542')->looksLikeIban());
        $this->assertFalse(Iban::of('026009593 1234567')->looksLikeIban());
    }

    public static function validIbans(): array
    {
        return [
            'Slovak' => [self::VALID_SK],
            'Slovak typed with spaces' => ['SK31 1200 0000 1987 4263 7541'],
            'German' => ['DE89 3704 0044 0532 0130 00'],
            'Maltese, 31 characters' => ['MT84MALT011000012345MTLCAST001S'],
        ];
    }

    #[DataProvider('validIbans')]
    public function test_a_correct_iban_has_valid_check_digits(string $typed): void
    {
        $this->assertTrue(Iban::of($typed)->hasValidCheckDigits());
    }

    public static function mistypedIbans(): array
    {
        return [
            'last digit changed' => ['SK3112000000198742637542'],
            'two digits swapped' => ['SK3112000000198742637514'],
            'too short' => ['SK31'],
            'too long' => ['SK3112000000198742637541123456789012'],
            'check digits not numbers' => ['SKAB12000000198742637541'],
            'country not letters' => ['1131120000001987426375'],
            'a stray character' => ['SK31-1200-0000-1987-4263-7541'],
            'empty' => [''],
        ];
    }

    #[DataProvider('mistypedIbans')]
    public function test_a_mistyped_iban_is_recognised(string $typed): void
    {
        $this->assertFalse(Iban::of($typed)->hasValidCheckDigits());
    }
}
