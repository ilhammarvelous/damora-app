<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\WorkSchedule;
use App\Support\WorkTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesWorkSchedules
{
    // Jam kerja Office: tujuh baris hari. Bawaan sama dengan referensi: Senin sampai Sabtu 08:00-17:00, istirahat 12:00-13:00 (48 jam per minggu)
    protected function makeOffice(Company $company, string $name = 'Office Hour', array $workDays = [1, 2, 3, 4, 5, 6], string $start = '08:00', string $end = '17:00', bool $active = true): WorkSchedule
    {
        $id = DB::table('work_schedules')->insertGetId(['company_id' => $company->id, 'name' => $name, 'type' => 'office', 'is_active' => $active]);

        DB::table('work_schedule_days')->insert(collect(range(1, 7))->map(
            fn (int $day) => $this->dayRow($id, 'office', $day, in_array($day, $workDays, true), $start, $end, '12:00', '13:00'),
        )->all());

        return WorkSchedule::withoutGlobalScopes()->findOrFail($id);
    }

    // Jam kerja Shift: satu baris jam untuk semua hari
    protected function makeShiftHours(Company $company, string $name = 'Shift Pagi', string $start = '08:00', string $end = '16:00', ?string $breakStart = '12:00', ?string $breakEnd = '13:00', bool $active = true): WorkSchedule
    {
        $id = DB::table('work_schedules')->insertGetId(['company_id' => $company->id, 'name' => $name, 'type' => 'shift', 'is_active' => $active]);

        DB::table('work_schedule_days')->insert([$this->dayRow($id, 'shift', 0, true, $start, $end, $breakStart, $breakEnd)]);

        return WorkSchedule::withoutGlobalScopes()->findOrFail($id);
    }

    protected function assignSchedule(int $employeeId, WorkSchedule|int $schedule): void
    {
        DB::table('employees')->where('id', $employeeId)->update(['work_schedule_id' => $schedule instanceof WorkSchedule ? $schedule->id : $schedule]);
    }

    // Pengajuan jadwal shift; bila belum ada kantor, dibuatkan kantor Fleksibel
    protected function insertSubmission(Company $company, int $userId, string $start, string $end, string $status = 'menunggu', ?int $locationId = null): int
    {
        $locationId ??= DB::table('locations')->where('company_id', $company->id)->value('id')
            ?? DB::table('locations')->insertGetId(['company_id' => $company->id, 'name' => 'Kantor Uji', 'gps_mode' => 'fleksibel']);

        return DB::table('shift_submissions')->insertGetId([
            'company_id' => $company->id, 'location_id' => $locationId, 'start_date' => $start, 'end_date' => $end,
            'manpower' => 1, 'status' => $status, 'submitted_by' => $userId,
            'decided_by' => $status === 'menunggu' ? null : $userId,
            'decided_at' => $status === 'menunggu' ? null : now(),
        ]);
    }

    protected function insertSubmissionEntry(int $submissionId, int $employeeId, string $date, ?int $scheduleId): void
    {
        DB::table('shift_submission_entries')->insert([
            'shift_submission_id' => $submissionId, 'employee_id' => $employeeId, 'work_date' => $date, 'work_schedule_id' => $scheduleId,
        ]);
    }

    // Jadwal shift yang sudah berlaku; $scheduleId kosong berarti libur
    protected function insertEmployeeShift(Company $company, int $employeeId, string $date, ?int $scheduleId, int $userId): int
    {
        return DB::table('employee_shifts')->insertGetId([
            'company_id' => $company->id, 'employee_id' => $employeeId, 'work_date' => $date, 'work_schedule_id' => $scheduleId,
            'submission_id' => $this->insertSubmission($company, $userId, $date, $date, 'disetujui'),
        ]);
    }

    protected function insertHoliday(Company $company, string $date, string $name = 'Libur Nasional', ?int $userId = null): int
    {
        $row = ['company_id' => $company->id, 'holiday_date' => $date, 'name' => $name];

        if (Schema::hasColumn('holidays', 'created_by')) {
            $row['created_by'] = $userId ?? DB::table('users')->where('company_id', $company->id)->value('id');
        }

        return DB::table('holidays')->insertGetId($row);
    }

    // Nama lama yang masih dipakai LeaveRequestTest
    protected function makeHoliday(Company $company, string $date, string $name = 'Libur'): int
    {
        return $this->insertHoliday($company, $date, $name);
    }

    protected function insertAttendanceDayRow(Company $company, int $employeeId, string $date, string $status = 'tepat_waktu'): int
    {
        return DB::table('attendance_days')->insertGetId([
            'company_id' => $company->id, 'employee_id' => $employeeId, 'work_date' => $date, 'status' => $status, 'late_minutes' => 0,
        ]);
    }

    private function dayRow(int $scheduleId, string $type, int $day, bool $active, string $start, string $end, ?string $breakStart, ?string $breakEnd): array
    {
        return [
            'work_schedule_id' => $scheduleId, 'schedule_type' => $type, 'day_of_week' => $day, 'is_active' => $active,
            'check_in_open_minutes' => 30, 'start_time' => $start, 'late_tolerance_minutes' => 5, 'end_time' => $end,
            'break_start_time' => $breakStart, 'break_end_time' => $breakEnd,
            'crosses_midnight' => WorkTime::crossesMidnight($start, $end),
            'work_minutes' => WorkTime::workMinutes($start, $end, $breakStart, $breakEnd),
        ];
    }
}
