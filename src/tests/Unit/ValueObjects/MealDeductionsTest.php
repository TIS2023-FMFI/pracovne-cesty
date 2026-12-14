<?php

namespace Tests\Unit\ValueObjects;

use App\Enums\Meal;
use App\ValueObjects\MealDeductions;
use PHPUnit\Framework\TestCase;

class MealDeductionsTest extends TestCase
{
    public function test_it_tells_which_meal_of_which_day_is_not_claimed(): void
    {
        $deductions = MealDeductions::fromFlags('100001', 2);

        $this->assertTrue($deductions->isDeducted(0, Meal::BREAKFAST));
        $this->assertFalse($deductions->isDeducted(0, Meal::LUNCH));
        $this->assertTrue($deductions->isDeducted(1, Meal::DINNER));
    }

    public function test_missing_days_are_claimed_in_full(): void
    {
        $deductions = MealDeductions::fromFlags('111', 3);

        $this->assertSame('111000000', $deductions->toFlags());
        $this->assertFalse($deductions->isDeducted(2, Meal::DINNER));
    }

    public function test_days_beyond_the_trip_are_dropped(): void
    {
        $this->assertSame('101', MealDeductions::fromFlags('101111', 1)->toFlags());
    }

    public function test_no_flags_mean_every_meal_is_claimed(): void
    {
        $this->assertSame('000000', MealDeductions::fromFlags(null, 2)->toFlags());
        $this->assertSame('000', MealDeductions::fromFlags('', 1)->toFlags());
    }

    public function test_a_day_outside_the_trip_is_never_deducted(): void
    {
        $this->assertFalse(MealDeductions::fromFlags('111', 1)->isDeducted(5, Meal::LUNCH));
    }

    public function test_it_is_built_from_the_ticked_meals(): void
    {
        $deductions = MealDeductions::fromTicked(2, fn (int $day, Meal $meal) => $day === 1 && $meal === Meal::LUNCH);

        $this->assertSame('000010', $deductions->toFlags());
    }
}
