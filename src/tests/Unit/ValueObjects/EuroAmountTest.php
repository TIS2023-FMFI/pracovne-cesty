<?php

namespace Tests\Unit\ValueObjects;

use App\ValueObjects\EuroAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Amounts in euros as people type them (QA 13. 12.): the usual ways are understood and kept in one form.
 */
class EuroAmountTest extends TestCase
{
    public static function understood(): array
    {
        return [
            'whole' => ['150', '150'],
            'decimal comma' => ['150,50', '150,50'],
            'decimal point' => ['150.5', '150,50'],
            'dash for no cents' => ['150,-', '150'],
            'euro sign' => ['12 €', '12'],
            'EUR' => ['12 EUR', '12'],
            'EUR in front' => ['EUR 350', '350'],
            'euro sign in front' => ['€12,50', '12,50'],
            'lower-case eur' => ['12eur', '12'],
            'thousands with a space' => ['1 250,50 €', '1250,50'],
            'thousands with a non-breaking space' => ["1\u{00A0}250", '1250'],
            'surrounding spaces' => ['  45,90 ', '45,90'],
            'zero cents' => ['80,00', '80'],
            'a dash after the cents' => ['12,5,-', '12,50'],
        ];
    }

    #[DataProvider('understood')]
    public function test_a_usual_way_of_writing_is_understood(string $typed, string $canonical): void
    {
        $this->assertSame($canonical, EuroAmount::parse($typed)?->canonical());
    }

    public static function notAnAmount(): array
    {
        return [['abc'], ['-20'], [''], ['12 USD'], ['1,234,56'], ['cca 100'], 'cents typed after a space' => ['150 50'], 'stray spaces' => ['1 2 3'], 'a lone euro sign' => ['€']];
    }

    #[DataProvider('notAnAmount')]
    public function test_anything_else_is_not_an_amount(string $typed): void
    {
        $this->assertNull(EuroAmount::parse($typed));
    }

    public function test_an_amount_typed_before_the_check_still_prints_as_typed(): void
    {
        $this->assertSame('cca 100', EuroAmount::of('cca 100')->forPaymentOrder());
        $this->assertSame('', EuroAmount::of('cca 100')->inWords());
    }

    public function test_an_understood_amount_prints_in_the_documents_forms(): void
    {
        $this->assertSame('150', EuroAmount::of('150,-')->forPaymentOrder());
        $this->assertSame('=150,-€', EuroAmount::of('150 €')->forControlSheet());
        $this->assertNotSame('', EuroAmount::of('150,-')->inWords());
    }
}
