<?php

namespace App\Services\Schedule;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Enums\ShiftSubmissionStatus;

class ShiftEntryGuard
{
    /**
     * @param  list<int>  $employeeIds
     * @param  list<string>  $dates
     * @return list<string> kunci "employee_id|Y-m-d" yang sudah punya absensi
     */
    public function lockedKeys(int $companyId, array $employeeIds, array $dates): array
    {
        if ($employeeIds === [] || $dates === []) {
            return [];
        }

        return DB::table('attendance_days')
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('work_date', $dates)
            ->where('status', '<>', 'izin')
            ->get(['employee_id', 'work_date'])
            ->map(fn ($row) => $row->employee_id.'|'.substr((string) $row->work_date, 0, 10))
            ->all();
    }

    /**
     * @param  list<string>  $keys  kunci "employee_id|Y-m-d" yang akan diubah
     *
     * @throws ValidationException
     */
    public function assertNoneLocked(int $companyId, array $keys, string $message): void
    {
        $employeeIds = array_values(array_unique(array_map(fn (string $key) => (int) explode('|', $key)[0], $keys)));
        $dates = array_values(array_unique(array_map(fn (string $key) => explode('|', $key)[1], $keys)));

        if (array_intersect($this->lockedKeys($companyId, $employeeIds, $dates), $keys) !== []) {
            throw ValidationException::withMessages(['entries' => $message]);
        }
    }

    /**
     * Karyawan dan tanggal yang masih menunggu keputusan di pengajuan lain.
     *
     * @param  list<int>  $employeeIds
     * @param  list<string>  $dates
     * @return list<string> kunci "employee_id|Y-m-d"
     */
    public function pendingKeys(int $companyId, array $employeeIds, array $dates): array
    {
        if ($employeeIds === [] || $dates === []) {
            return [];
        }

        return DB::table('shift_submission_entries as e')
            ->join('shift_submissions as s', 's.id', '=', 'e.shift_submission_id')
            ->where('s.company_id', $companyId)
            ->where('s.status', 'menunggu') // ShiftSubmissionStatus::PENDING
            ->whereIn('e.employee_id', $employeeIds)
            ->whereIn('e.work_date', $dates)
            ->get(['e.employee_id', 'e.work_date'])
            ->map(fn ($row) => $row->employee_id.'|'.substr((string) $row->work_date, 0, 10))
            ->all();
    }
}
