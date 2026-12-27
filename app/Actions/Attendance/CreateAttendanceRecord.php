<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceAdjustment;
use App\Enums\AttendanceLogType;
use App\Enums\AuditAction;
use App\Models\AttendanceDay;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendancePhotos;
use App\Services\Attendance\AttendanceScheduleSnapshot;
use App\Services\Attendance\LinkedOvertime;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\Payroll\PayrollLock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CreateAttendanceRecord
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceScheduleSnapshot $snapshots,
        private readonly AttendanceCalculator $calculator,
        private readonly AttendancePhotos $photos,
        private readonly FileStorage $files,
        private readonly PayrollLock $payroll,
        private readonly LinkedOvertime $overtime,
    ) {}

    /**
     * Owner mencatat kehadiran manual: satu hari satu karyawan, masuk wajib, pulang opsional.
     *
     * @param  array<string, mixed>  $data  employee_id, location_id, clock_in_at, clock_out_at, adjustment, overtime_starts_at, overtime_ends_at, overtime_reason
     *
     * @throws ValidationException
     */
    public function execute(User $actor, array $data, ?UploadedFile $photoIn, ?UploadedFile $photoOut, ?string $device = null, ?string $ip = null): AttendanceDay
    {
        $companyId = (int) $actor->company_id;
        $timezone = $actor->company->timezone;

        [$in, $out] = $this->calculator->parse((string) $data['clock_in_at'], $data['clock_out_at'] ?? null, $timezone);
        $workDate = $in->toDateString();
        $adjustment = AttendanceAdjustment::tryFrom((string) ($data['adjustment'] ?? '')) ?? AttendanceAdjustment::NORMAL;

        // Hanya karyawan dan kantor perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employee = Employee::listing()->where('employees.company_id', $companyId)->where('employees.id', (int) $data['employee_id'])->first();

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Karyawan tidak ditemukan.']);
        }

        if ($workDate < $employee->start_date->toDateString() || ($employee->end_date !== null && $workDate > $employee->end_date->toDateString())) {
            throw ValidationException::withMessages(['clock_in_at' => 'Karyawan belum bekerja atau sudah berhenti pada tanggal ini.']);
        }

        $location = Location::query()->where('company_id', $companyId)->find((int) $data['location_id']);

        if ($location === null || ! $location->is_active) {
            throw ValidationException::withMessages(['location_id' => 'Kantor tidak ditemukan atau tidak aktif.']);
        }

        if (! DB::table('location_employees')->where('location_id', $location->id)->where('employee_id', $employee->id)->exists()) {
            throw ValidationException::withMessages(['location_id' => 'Karyawan belum ditempatkan di kantor ini.']);
        }

        $this->payroll->assertEffectiveAfterFinal($companyId, $workDate, 'clock_in_at');

        // Pemrosesan foto yang berat dilakukan sebelum transaksi dibuka
        $jpegIn = $photoIn === null ? null : $this->photos->prepare($photoIn, 'photo_in');
        $jpegOut = $photoOut === null ? null : $this->photos->prepare($photoOut, 'photo_out');
        $storedKeys = [];

        try {
            return DB::transaction(function () use (&$storedKeys, $actor, $data, $companyId, $timezone, $device, $ip, $employee, $location, $in, $out, $workDate, $adjustment, $jpegIn, $jpegOut, $photoIn, $photoOut) {
                DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();

                $day = AttendanceDay::query()->where('employee_id', $employee->id)->where('work_date', $workDate)->lockForUpdate()->first();

                if ($day !== null && $day->isLeave()) {
                    throw ValidationException::withMessages(['clock_in_at' => 'Karyawan berstatus izin pada tanggal ini. Batalkan izinnya di menu Izin lebih dulu.']);
                }

                if ($day !== null && $day->logs()->exists()) {
                    throw ValidationException::withMessages(['clock_in_at' => 'Karyawan sudah punya kehadiran pada tanggal ini. Ubah datanya lewat tombol Ubah.']);
                }

                $snapshot = $this->snapshots->forDate($employee, $workDate, $timezone);
                $summary = $this->calculator->summarize($snapshot['scheduled_start_at'], $snapshot['scheduled_end_at'], $snapshot['scheduled_tolerance_minutes'], $in, $out, $adjustment);

                $day ??= new AttendanceDay();
                $day->forceFill($snapshot + $summary + [
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'employee_id' => $employee->id,
                    'work_date' => $workDate,
                    'clock_in_at' => $in->utc(),
                    'clock_out_at' => $out?->utc(),
                    'leave_request_id' => null,
                ])->save();

                $retainUntil = $in->addMonths(AttendancePhotos::RETENTION_MONTHS);

                foreach ([
                    [AttendanceLogType::CHECK_IN, $in, $jpegIn, $photoIn],
                    [AttendanceLogType::CHECK_OUT, $out, $jpegOut, $photoOut],
                ] as [$type, $at, $jpeg, $upload]) {
                    if ($at === null) {
                        continue;
                    }

                    $file = $jpeg === null ? null : $this->photos->store($actor, $jpeg, $upload->getClientOriginalName(), $retainUntil);
                    $storedKeys[] = $file?->storage_key;

                    (new AttendanceLog())->forceFill([
                        'idempotency_key' => (string) Str::uuid(),
                        'attendance_day_id' => $day->id,
                        'employee_id' => $employee->id,
                        'log_type' => $type,
                        'device_info' => $device,
                        'ip_address' => $ip,
                        'location_id' => $location->id,
                        'recorded_by' => $actor->id,
                        'occurred_at' => $at->utc(),
                        'photo_file_id' => $file?->id,
                    ])->save();
                }

                $this->overtime->sync($actor, $day, $employee, $data);

                $this->audit->record($actor, AuditAction::CREATE, $day, new: $day->auditSnapshot());

                return $day;
            });
        } catch (UniqueConstraintViolationException) {
            $this->cleanup($storedKeys);

            throw ValidationException::withMessages(['clock_in_at' => 'Karyawan sudah punya kehadiran pada tanggal ini.']);
        } catch (Throwable $e) {
            // Transaksi sudah dibatalkan; berkas fisiknya perlu dibersihkan sendiri
            $this->cleanup($storedKeys);

            throw $e;
        }
    }

    /** @param  list<string|null>  $keys */
    private function cleanup(array $keys): void
    {
        foreach ($keys as $key) {
            $this->files->deleteQuietly($key);
        }
    }
}
