<?php

namespace Tests\Unit\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use PHPUnit\Framework\TestCase;

/**
 * The days PritomnostGateway writes an absence for: every calendar day the trip touches.
 */
class AbsenceDaysOfTripTest extends TestCase
{
    public function test_date_range_calculation_same_day_ends_morning()
    {
        $startDate = Carbon::create(2024, 12, 25, 8, 45, 0);
        $endDate = Carbon::create(2024, 12, 25, 10, 30, 0);

        $dateRange = CarbonPeriod::create($startDate->copy()->startOfDay(), '1 day', $endDate->copy()->startOfDay());

        $expectedDates = [
            '2024-12-25',
        ];

        $this->assertEquals($expectedDates, array_map(function ($date) {
            return $date->format('Y-m-d');
        }, iterator_to_array($dateRange)));
    }

    public function test_date_range_calculation_same_day_ends_afternoon()
    {
        $startDate = Carbon::create(2024, 12, 25, 8, 45, 0);
        $endDate = Carbon::create(2024, 12, 25, 12, 30, 0);

        $dateRange = CarbonPeriod::create($startDate->copy()->startOfDay(), '1 day', $endDate->copy()->startOfDay());

        $expectedDates = [
            '2024-12-25',
        ];

        $this->assertEquals($expectedDates, array_map(function ($date) {
            return $date->format('Y-m-d');
        }, iterator_to_array($dateRange)));
    }

    public function test_date_range_calculation_different_days_ends_morning()
    {
        $startDate = Carbon::create(2024, 12, 25, 8, 45, 0);
        $endDate = Carbon::create(2024, 12, 30, 10, 45, 0);

        $dateRange = CarbonPeriod::create($startDate->copy()->startOfDay(), '1 day', $endDate->copy()->startOfDay());

        $expectedDates = [
            '2024-12-25',
            '2024-12-26',
            '2024-12-27',
            '2024-12-28',
            '2024-12-29',
            '2024-12-30',
        ];

        $this->assertEquals($expectedDates, array_map(function ($date) {
            return $date->format('Y-m-d');
        }, iterator_to_array($dateRange)));
    }

    public function test_date_range_calculation_different_days_bugged()
    {
        $startDate = Carbon::create(2024, 12, 25, 8, 45, 0);
        $endDate = Carbon::create(2024, 12, 30, 7, 45, 0);

        $dateRange = CarbonPeriod::create($startDate, '1 day', $endDate);

        $expectedDates = [
            '2024-12-25',
            '2024-12-26',
            '2024-12-27',
            '2024-12-28',
            '2024-12-29',
        ];

        $this->assertEquals($expectedDates, array_map(function ($date) {
            return $date->format('Y-m-d');
        }, iterator_to_array($dateRange)));
    }

    public function test_date_range_calculation_different_days_fixed()
    {
        $startDate = Carbon::create(2024, 12, 25, 8, 45, 0);
        $endDate = Carbon::create(2024, 12, 30, 7, 45, 0);

        $dateRange = CarbonPeriod::create(
            $startDate->copy()->startOfDay(),
            '1 day',
            $endDate->copy()->startOfDay()
        );

        $expectedDates = [
            '2024-12-25',
            '2024-12-26',
            '2024-12-27',
            '2024-12-28',
            '2024-12-29',
            '2024-12-30',
        ];

        $this->assertEquals($expectedDates, array_map(function ($date) {
            return $date->format('Y-m-d');
        }, iterator_to_array($dateRange)));
    }
}
