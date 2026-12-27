<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use App\Services\Schedule\ShiftResolver;
use App\Support\CompanyTime;

class AttendanceScheduleSnapshot
{
    public function __construct(private readonly ShiftResolver $resolver) {}

    /** @return array<string, mixed> kolom jadwal pada attendance_days */
    public function forDate(Employee $employee, string $date, string $timezone): array
    {
        $blank = [
            'schedule_id' => null,
            'scheduled_clock_in' => null, 'scheduled_break_start' => null, 'scheduled_break_end' => null, 'scheduled_clock_out' => null,
            'scheduled_start_at' => null, 'scheduled_end_at' => null,
            'scheduled_tolerance_minutes' => 0,
        ];

        $resolved = $this->resolver->resolve($employee, $date);

        if ($resolved->schedule === null) {
            return $blank;
        }

        $blank['schedule_id'] = $resolved->schedule->id;

        // Hari libur atau belum dijadwalkan: jam kerja kosong, kehadiran tetap bisa dicatat
        if (! $resolved->isWorking() || $resolved->day === null) {
            return $blank;
        }

        $day = $resolved->day;
        $start = CompanyTime::parse($date.'T'.$day->hm('start_time'), $timezone);
        $end = CompanyTime::parse($date.'T'.$day->hm('end_time'), $timezone);

        if ($day->crosses_midnight) {
            $end = $end->addDay();
        }

        return [
            'schedule_id' => $resolved->schedule->id,
            'scheduled_clock_in' => $day->hm('start_time'),
            'scheduled_break_start' => $day->hm('break_start_time'),
            'scheduled_break_end' => $day->hm('break_end_time'),
            'scheduled_clock_out' => $day->hm('end_time'),
            'scheduled_start_at' => $start->utc(),
            'scheduled_end_at' => $end->utc(),
            'scheduled_tolerance_minutes' => (int) $day->late_tolerance_minutes,
        ];
    }
}
