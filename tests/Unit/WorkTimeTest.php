<?php

namespace Tests\Unit;

use App\Support\WorkTime;
use PHPUnit\Framework\TestCase;

class WorkTimeTest extends TestCase
{
    public function test_span_and_midnight_crossing(): void
    {
        $this->assertSame(540, WorkTime::span('08:00', '17:00'));
        $this->assertSame(480, WorkTime::span('22:00', '06:00')); // selesai lebih awal dari mulai: keesokan harinya
        $this->assertTrue(WorkTime::crossesMidnight('22:00', '06:00'));
        $this->assertFalse(WorkTime::crossesMidnight('08:00', '17:00'));
        $this->assertSame(480, WorkTime::minutes('08:00:00')); // detik diabaikan
    }

    public function test_work_minutes_subtract_the_break(): void
    {
        $this->assertSame(480, WorkTime::workMinutes('08:00', '17:00', '12:00', '13:00'));
        $this->assertSame(540, WorkTime::workMinutes('08:00', '17:00', null, null));
        $this->assertSame(420, WorkTime::workMinutes('22:00', '06:00', '01:00', '02:00')); // istirahat setelah tengah malam
    }

    public function test_break_must_fit_inside_working_hours(): void
    {
        $this->assertTrue(WorkTime::breakFits('08:00', '17:00', '12:00', '13:00'));
        $this->assertTrue(WorkTime::breakFits('22:00', '06:00', '23:00', '00:30'));
        $this->assertFalse(WorkTime::breakFits('08:00', '17:00', '17:00', '18:00'));
        $this->assertFalse(WorkTime::breakFits('08:00', '17:00', '13:00', '12:00')); // selesai sebelum mulai
        $this->assertFalse(WorkTime::breakFits('08:00', '17:00', '07:00', '08:30'));
    }

    public function test_format(): void
    {
        $this->assertSame('7j 0m', WorkTime::format(420));
        $this->assertSame('48j 0m', WorkTime::format(2880));
        $this->assertSame('7j 30m', WorkTime::format(450));
    }
}
