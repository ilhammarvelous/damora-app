<?php

namespace Tests\Unit;

use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class CompanyTimeTest extends TestCase
{
    public function test_local_time_is_converted_to_utc(): void
    {
        $jakarta = CompanyTime::parse('2026-12-02T08:00', 'Asia/Jakarta');
        $jayapura = CompanyTime::parse('2026-12-02T08:00', 'Asia/Jayapura');

        $this->assertSame('2026-12-02 01:00:00', $jakarta->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01 23:00:00', $jayapura->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(0, $jakarta->second);
    }

    public function test_invalid_values_return_null(): void
    {
        $this->assertNull(CompanyTime::parse('2026-02-31T08:00', 'Asia/Jakarta'));
        $this->assertNull(CompanyTime::parse('2026-12-02 08:00', 'Asia/Jakarta'));
        $this->assertNull(CompanyTime::parse('besok pagi', 'Asia/Jakarta'));
        $this->assertNull(CompanyTime::parse('2026-12-02T25:00', 'Asia/Jakarta'));
    }

    public function test_format_round_trips_and_today_uses_company_zone(): void
    {
        $utc = CarbonImmutable::parse('2026-12-02 17:30:00', 'UTC');

        $this->assertSame('2026-12-03T00:30', CompanyTime::format($utc, 'Asia/Jakarta'));
        $this->assertSame('2026-12-02T17:30', CompanyTime::format($utc, 'UTC'));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', CompanyTime::today('Asia/Jakarta'));
    }
}
