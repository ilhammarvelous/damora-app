<?php

namespace App\Services\Leave;

use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveAttendanceMarker
{
    /**
     * Gagal bila ada tanggal yang sudah punya catatan absensi selain alpa.
     * Tanggal berstatus alpa boleh dikoreksi menjadi izin.
     *
     * @param  list<string>  $dates
     *
     * @throws ValidationException
     */
    public function assertFree(int $employeeId, array $dates, string $errorKey): void
    {
        $blocked = $this->blockedDates($employeeId, $dates, false);

        if ($blocked !== []) {
            throw $this->conflict($blocked, $errorKey);
        }
    }

    /**
     * Menandai hari-hari izin. Harus dipanggil di dalam transaksi.
     * Baris alpa diubah menjadi izin; tanggal tanpa baris dibuatkan baris baru.
     *
     * @param  list<array{date: string, schedule_id: int}>  $days
     *
     * @throws ValidationException
     */
    public function mark(LeaveRequest $leave, array $days): void
    {
        $dates = array_column($days, 'date');

        $existing = DB::table('attendance_days')
            ->where('employee_id', $leave->employee_id)
            ->whereIn('work_date', $dates)
            ->lockForUpdate()
            ->get(['id', 'work_date', 'status'])
            ->keyBy(fn ($row) => substr((string) $row->work_date, 0, 10));

        $blocked = $existing->filter(fn ($row) => $row->status !== 'alpa')->keys()->all();
        if ($blocked !== []) {
            throw $this->conflict($blocked, 'leave_request');
        }

        $now = now();
        $inserts = [];

        foreach ($days as $day) {
            $row = $existing->get($day['date']);

            if ($row !== null) {
                DB::table('attendance_days')->where('id', $row->id)->update([
                    'status' => 'izin',
                    'leave_request_id' => $leave->id,
                    'schedule_id' => $day['schedule_id'],
                    'late_minutes' => 0,
                    'work_minutes' => null,
                    'updated_at' => $now,
                ]);

                continue;
            }

            $inserts[] = [
                'company_id' => $leave->company_id,
                'employee_id' => $leave->employee_id,
                'work_date' => $day['date'],
                'schedule_id' => $day['schedule_id'],
                'status' => 'izin',
                'leave_request_id' => $leave->id,
                'late_minutes' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($inserts !== []) {
            DB::table('attendance_days')->insert($inserts);
        }
    }

    /**
     * Membersihkan penanda saat pengajuan dibatalkan. Tanggal yang sudah lewat kembali menjadi alpa
     * (tidak ada absensi di sana), sedangkan tanggal hari ini dan mendatang dihapus barisnya.
     * Harus dipanggil di dalam transaksi. Mengembalikan jumlah baris yang dibersihkan.
     */
    public function clear(LeaveRequest $leave, string $today): int
    {
        $rows = DB::table('attendance_days')
            ->where('leave_request_id', $leave->id)
            ->lockForUpdate()
            ->get(['id', 'work_date']);

        $now = now();

        foreach ($rows as $row) {
            if (substr((string) $row->work_date, 0, 10) < $today) {
                DB::table('attendance_days')->where('id', $row->id)->update([
                    'status' => 'alpa',
                    'leave_request_id' => null,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('attendance_days')->where('id', $row->id)->delete();
            }
        }

        return $rows->count();
    }

    /**
     * @param  list<string>  $dates
     * @return list<string>
     */
    private function blockedDates(int $employeeId, array $dates, bool $lock): array
    {
        return DB::table('attendance_days')
            ->where('employee_id', $employeeId)
            ->whereIn('work_date', $dates)
            ->where('status', '<>', 'alpa')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->pluck('work_date')
            ->map(fn ($date) => substr((string) $date, 0, 10))
            ->all();
    }

    /** @param  list<string>  $dates */
    private function conflict(array $dates, string $key): ValidationException
    {
        sort($dates);

        $shown = array_map(fn (string $date) => Carbon::parse($date)->format('d/m/Y'), array_slice($dates, 0, 3));
        $rest = count($dates) - 3;
        $text = implode(', ', $shown).($rest > 0 ? " dan {$rest} tanggal lainnya" : '');

        return ValidationException::withMessages([
            $key => "Sudah ada catatan absensi pada {$text}, sehingga tidak bisa dijadikan izin.",
        ]);
    }
}
