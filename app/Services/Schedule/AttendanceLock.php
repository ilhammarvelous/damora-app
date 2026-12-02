<?php

namespace App\Services\Schedule;

use Illuminate\Support\Facades\DB;

class AttendanceLock
{
    /**
     * Apakah salah satu karyawan sudah punya absensi pada rentang tanggal (to kosong = tanpa batas akhir).
     *
     * @param  list<int>  $employeeIds
     */
    public function hasAttendance(array $employeeIds, string $from, ?string $to = null): bool
    {
        if ($employeeIds === []) {
            return false;
        }

        return DB::table('attendance_days')
            ->whereIn('employee_id', $employeeIds)
            ->where('status', '<>', 'izin')
            ->where('work_date', '>=', $from)
            ->when($to !== null, fn ($query) => $query->where('work_date', '<=', $to))
            ->exists();
    }

    /**
     * Pasangan karyawan dan tanggal yang sudah punya absensi.
     *
     * @param  list<int>  $employeeIds
     * @return array<string, true> kunci "idKaryawan|Y-m-d"
     */
    public function lockedMap(array $employeeIds, string $from, string $to): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $map = [];

        $rows = DB::table('attendance_days')
            ->whereIn('employee_id', $employeeIds)
            ->where('status', '<>', 'izin')
            ->whereBetween('work_date', [$from, $to])
            ->get(['employee_id', 'work_date']);

        foreach ($rows as $row) {
            $map[$row->employee_id.'|'.substr((string) $row->work_date, 0, 10)] = true;
        }

        return $map;
    }
}
