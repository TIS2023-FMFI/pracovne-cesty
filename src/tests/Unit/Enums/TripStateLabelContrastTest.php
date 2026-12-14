<?php

namespace Tests\Unit\Enums;

use App\Enums\TripState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The words on a state badge must be readable on the state's colour (WCAG AA for normal text).
 */
class TripStateLabelContrastTest extends TestCase
{
    private const MINIMUM_CONTRAST = 4.5;

    public static function states(): array
    {
        return array_map(fn (TripState $state) => [$state], TripState::cases());
    }

    #[DataProvider('states')]
    public function test_label_text_is_readable_on_the_state_colour(TripState $state): void
    {
        $contrast = self::contrast($state->labelTextColor(), $state->iconColor());

        $this->assertGreaterThanOrEqual(self::MINIMUM_CONTRAST, $contrast, $state->name.' has contrast '.$contrast);
    }

    private static function contrast(string $first, string $second): float
    {
        [$lighter, $darker] = [max(self::luminance($first), self::luminance($second)), min(self::luminance($first), self::luminance($second))];

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$red, $green, $blue] = array_map(
            fn (string $channel) => self::linear(hexdec($channel) / 255),
            str_split(ltrim($hex, '#'), 2)
        );

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    private static function linear(float $channel): float
    {
        return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }
}
