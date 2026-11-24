<?php

namespace Tests\Unit\Support;

use App\Support\AmountInWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The amount written out in Slovak on the payment order ("Slovom: Tristopäťdesiat €", task 1.6.3). */
class AmountInWordsTest extends TestCase
{
    public static function amounts(): array
    {
        return [
            'one' => [1, 0, 'Jeden €'],
            'teen' => [12, 0, 'Dvanásť €'],
            'tens and one' => [21, 0, 'Dvadsaťjeden €'],
            'tens and two' => [42, 0, 'Štyridsaťdva €'],
            'hundred' => [100, 0, 'Sto €'],
            'two hundred' => [200, 0, 'Dvesto €'],
            'the sample' => [350, 0, 'Tristopäťdesiat €'],
            'hundred and one' => [101, 0, 'Stojeden €'],
            'thousand' => [1000, 0, 'Tisíc €'],
            'two thousand' => [2000, 0, 'Dvetisíc €'],
            'thousands and hundreds' => [1250, 0, 'Tisícdvestopäťdesiat €'],
            'twenty-one thousand' => [21000, 0, 'Dvadsaťjedentisíc €'],
            'one cent' => [10, 1, 'Desať € a jeden cent'],
            'a few cents' => [10, 3, 'Desať € a tri centy'],
            'cents' => [350, 50, 'Tristopäťdesiat € a päťdesiat centov'],
            'only cents' => [0, 99, 'Nula € a deväťdesiatdeväť centov'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_an_amount_is_written_out(int $euros, int $cents, string $words): void
    {
        $this->assertSame($words, AmountInWords::of($euros, $cents));
    }
}
