<?php

namespace Tests\Unit;

use App\Support\WeekRange;
use PHPUnit\Framework\TestCase;

class WeekRangeTest extends TestCase
{
    public function test_any_date_maps_to_the_monday_of_its_week(): void
    {
        $this->assertSame('2026-12-07', WeekRange::monday('2026-12-09', '2026-12-15')->toDateString());
        $this->assertSame('2026-12-07', WeekRange::monday('2026-12-07', '2026-12-15')->toDateString()); // Senin tetap
        $this->assertSame('2026-12-07', WeekRange::monday('2026-12-13', '2026-12-15')->toDateString()); // Minggu masuk minggu yang sama
    }

    public function test_invalid_input_falls_back_to_the_current_week(): void
    {
        foreach ([null, 'abc', '2026-02-30', '1999-12-31', '2100-01-01', ['2026-12-09'], '09-12-2026', ''] as $value) {
            $this->assertSame('2026-12-14', WeekRange::monday($value, '2026-12-15')->toDateString());
        }
    }
}
