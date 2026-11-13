<?php

namespace Tests\Unit\Support;

use App\Support\SlovakDate;
use Carbon\Carbon;
use DateTime;
use PHPUnit\Framework\TestCase;

class SlovakDateTest extends TestCase
{
    public function test_date_has_no_leading_zeros_and_spaces_after_the_dots(): void
    {
        $this->assertSame('3. 12. 2026', SlovakDate::date(Carbon::create(2026, 12, 3, 8, 5)));
        $this->assertSame('1. 2. 2027', SlovakDate::date(new DateTime('2027-02-01 00:00')));
    }

    public function test_time_is_two_digits_each(): void
    {
        $this->assertSame('08:05', SlovakDate::time(Carbon::create(2026, 12, 3, 8, 5)));
    }

    public function test_midnight_is_zero_hours(): void
    {
        $this->assertSame('00:00', SlovakDate::time(Carbon::create(2026, 12, 3, 0, 0)));
        $this->assertSame('3. 12. 2026 00:00', SlovakDate::dateTime(Carbon::create(2026, 12, 3, 0, 0)));
    }

    public function test_date_with_time(): void
    {
        $this->assertSame('13. 11. 2026 16:30', SlovakDate::dateTime(Carbon::create(2026, 11, 13, 16, 30)));
    }

    public function test_nothing_is_an_empty_string(): void
    {
        $this->assertSame('', SlovakDate::date(null));
        $this->assertSame('', SlovakDate::time(null));
        $this->assertSame('', SlovakDate::dateTime(null));
    }
}
