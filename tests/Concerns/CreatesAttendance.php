<?php

namespace Tests\Concerns;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait CreatesAttendance
{
    public const MOBILE_UA = 'DamoraMobile/1.0 (Android 14; Pixel 7)';
    public const CHROME_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    // Waktu lokal Jakarta (Y-m-d\TH:i) menjadi teks instan UTC yang aman untuk basis data
    protected function utcAt(string $local): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $local, 'Asia/Jakarta')->utc()->format('Y-m-d H:i:sP');
    }

    // Nilai kolom waktu dari basis data sebagai "Y-m-d H:i" UTC
    protected function stored(object $row, string $column): string
    {
        return CarbonImmutable::parse($row->{$column})->utc()->format('Y-m-d H:i');
    }

    // Kehadiran lengkap beserta catatan masuk dan pulang (mobile: ada koordinat dan jarak; selain itu dari website)
    protected function seedAttendance(Company $company, int $employeeId, int $locationId, int $userId, string $date, string $in, ?string $out = null, bool $mobile = false, int $late = 0, int $early = 0, ?int $scheduleId = null): int
    {
        $inAt = $this->utcAt($date.'T'.$in);
        $outAt = $out === null ? null : $this->utcAt($date.'T'.$out);

        $dayId = DB::table('attendance_days')->insertGetId([
            'company_id' => $company->id, 'employee_id' => $employeeId, 'work_date' => $date, 'schedule_id' => $scheduleId,
            'clock_in_at' => $inAt, 'clock_out_at' => $outAt,
            'work_minutes' => $outAt === null ? null : (int) CarbonImmutable::parse($inAt)->diffInMinutes(CarbonImmutable::parse($outAt)),
            'late_minutes' => $late, 'early_leave_minutes' => $early,
            'status' => $late > 0 ? 'terlambat' : 'tepat_waktu',
        ]);

        foreach ([['masuk', $inAt], ['pulang', $outAt]] as [$type, $at]) {
            if ($at === null) {
                continue;
            }

            DB::table('attendance_logs')->insert([
                'idempotency_key' => (string) Str::uuid(), 'attendance_day_id' => $dayId, 'employee_id' => $employeeId,
                'log_type' => $type, 'location_id' => $locationId, 'recorded_by' => $userId, 'occurred_at' => $at,
                'device_info' => $mobile ? self::MOBILE_UA : self::CHROME_UA,
                'latitude' => $mobile ? -7.257472 : null, 'longitude' => $mobile ? 112.752088 : null,
                'gps_accuracy_m' => $mobile ? 8 : null,
                'distance_m' => $mobile ? 12.5 : null, 'geofence_radius_m' => $mobile ? 50 : null, 'within_geofence' => $mobile ? true : null,
            ]);
        }

        return $dayId;
    }

    // Hari izin: baris absensi berstatus izin yang terhubung ke pengajuan izin
    protected function seedLeaveDay(Company $company, int $employeeId, int $userId, string $date): int
    {
        $typeId = DB::table('leave_types')->where('company_id', $company->id)->value('id') ?? $this->makeLeaveType($company)->id;
        $leaveId = $this->insertLeave($company, $employeeId, (int) $typeId, $date, $date, 'disetujui', $userId);

        return DB::table('attendance_days')->insertGetId([
            'company_id' => $company->id, 'employee_id' => $employeeId, 'work_date' => $date,
            'status' => 'izin', 'late_minutes' => 0, 'leave_request_id' => $leaveId,
        ]);
    }

    // Lembur yang sudah disetujui; $attendanceDayId mengisi hubungan ke kehadiran
    protected function seedOvertime(Company $company, int $employeeId, int $userId, string $start, string $end, ?int $attendanceDayId = null): int
    {
        $s = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $start, 'Asia/Jakarta')->utc();
        $e = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $end, 'Asia/Jakarta')->utc();

        return DB::table('overtime_records')->insertGetId([
            'company_id' => $company->id, 'employee_id' => $employeeId,
            'starts_at' => $s->format('Y-m-d H:i:sP'), 'ends_at' => $e->format('Y-m-d H:i:sP'),
            'duration_minutes' => (int) $s->diffInMinutes($e), 'reason' => 'Lembur uji', 'status' => 'disetujui',
            'requested_by' => $userId, 'decided_by' => $userId, 'decided_at' => now(), 'attendance_day_id' => $attendanceDayId,
        ]);
    }
}
