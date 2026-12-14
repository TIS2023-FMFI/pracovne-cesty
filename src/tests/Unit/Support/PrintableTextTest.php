<?php

namespace Tests\Unit\Support;

use App\Support\PrintableText;
use PHPUnit\Framework\TestCase;

class PrintableTextTest extends TestCase
{
    public function test_invisible_characters_are_dropped(): void
    {
        $this->assertSame('abcdef', PrintableText::clean("a\u{200B}b\u{FEFF}c\u{00AD}d\u{200E}e\x0Bf"));
    }

    public function test_visible_text_line_breaks_and_tabs_stay(): void
    {
        $text = "Účasť – ďakujeme.\nDruhý riadok\tstĺpec & 100 %";

        $this->assertSame($text, PrintableText::clean($text));
    }

    public function test_only_strings_in_template_data_are_cleaned(): void
    {
        $date = new \DateTime('2026-03-10');

        $cleaned = PrintableText::cleanAll(['place' => "Wien\u{200B}", 'days' => 3, 'start' => $date, 'paid' => true]);

        $this->assertSame(['place' => 'Wien', 'days' => 3, 'start' => $date, 'paid' => true], $cleaned);
    }

    public function test_text_that_is_not_valid_utf8_is_left_as_it_is(): void
    {
        $this->assertSame("\xC3\x28", PrintableText::clean("\xC3\x28"));
    }
}
