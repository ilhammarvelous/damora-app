<?php

namespace App\Services\Leave;

use App\Models\Employee;
use App\Services\Schedule\ShiftResolver;

class LeaveDayCalculator
{
    public function __construct(private readonly ShiftResolver $resolver) {}

    /**
     * Tanggal yang benar-benar hari kerja karyawan (roster, penerapan, atau shift default),
     * tanpa hari libur, hari bukan kerja, dan tanggal di luar masa kerja.
     * Karyawan harus memuat kolom id, company_id, start_date, dan end_date (Employee::listing()).
     *
     * @return list<array{date: string, schedule_id: int}>
     */
    public function workDays(Employee $employee, string $from, string $to): array
    {
        $range = $this->resolver->resolveRange(collect([$employee]), $from, $to)[(int) $employee->id] ?? [];

        $days = [];

        foreach ($range as $date => $result) {
            if ($result->isWorking()) {
                $days[] = ['date' => (string) $date, 'schedule_id' => (int) $result->scheduleId()];
            }
        }

        return $days;
    }
}
