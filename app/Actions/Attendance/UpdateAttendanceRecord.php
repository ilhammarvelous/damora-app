<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceAdjustment;
use App\Enums\AttendanceLogType;
use App\Enums\AuditAction;
use App\Models\AttendanceDay;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendancePhotos;
use App\Services\Attendance\LinkedOvertime;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\Payroll\PayrollLock;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class UpdateAttendanceRecord
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceCalculator $calculator,
        private readonly AttendancePhotos $photos,
        private readonly FileStorage $files,
        private readonly PayrollLock $payroll,
        private readonly LinkedOvertime $overtime,
    ) {}

    /**
     * Mengubah waktu, status presensi, foto, dan lembur terhubung. Tanggal dan kantor tidak berubah.
     * Pulang dikosongkan: catatan pulang dihapus. Jadwal yang tersalin saat dibuat tetap dipakai.
     *
     * @param  array<string, mixed>  $data  clock_in_at, clock_out_at, adjustment, remove_photo_in, remove_photo_out, overtime_*
     *
     * @throws ValidationException
     */
        public function execute(User $actor, AttendanceDay $day, array $data, ?UploadedFile $photoIn, ?UploadedFile $photoOut, ?string $device = null, ?string $ip = null): AttendanceDay
    {
        $companyId = (int) $actor->company_id;
        $timezone = $actor->company->timezone;

        [$in, $out] = $this->calculator->parse((string) $data['clock_in_at'], $data['clock_out_at'] ?? null, $timezone);
        $adjustment = AttendanceAdjustment::tryFrom((string) ($data['adjustment'] ?? '')) ?? $day->adjustment;
        $removeIn = (bool) ($data['remove_photo_in'] ?? false);
        $removeOut = (bool) ($data['remove_photo_out'] ?? false);

        $jpegIn = $photoIn === null ? null : $this->photos->prepare($photoIn, 'photo_in');
        $jpegOut = $photoOut === null ? null : $this->photos->prepare($photoOut, 'photo_out');
        $newKeys = [];
        $oldKeys = [];

        try {
            $result = DB::transaction(function () use (&$newKeys, &$oldKeys, $actor, $day, $data, $device, $ip, $companyId, $in, $out, $adjustment, $removeIn, $removeOut, $jpegIn, $jpegOut, $photoIn, $photoOut) {
                $locked = AttendanceDay::query()->whereKey($day->id)->lockForUpdate()->firstOrFail();
                DB::table('employees')->where('id', $locked->employee_id)->lockForUpdate()->first();

                if ($locked->isLeave()) {
                    throw ValidationException::withMessages(['attendance' => 'Hari izin dikelola di menu Izin. Batalkan izinnya di sana.']);
                }

                $logs = $locked->logs()->get()->keyBy(fn (AttendanceLog $log) => $log->log_type->value);
                $checkIn = $logs->get('masuk');

                if ($checkIn === null) {
                    throw ValidationException::withMessages(['attendance' => 'Data ini belum punya catatan masuk. Tambahkan lewat tombol tambah.']);
                }

                if ($in->toDateString() !== $locked->work_date->toDateString()) {
                    throw ValidationException::withMessages(['clock_in_at' => 'Tanggal waktu hadir tidak boleh diubah. Hapus data ini lalu tambahkan ulang untuk tanggal lain.']);
                }

                $this->payroll->assertEffectiveAfterFinal($companyId, $locked->work_date->toDateString(), 'clock_in_at');

                $before = $locked->auditSnapshot();

                $summary = $this->calculator->summarize(
                    $locked->scheduled_start_at, $locked->scheduled_end_at, (int) $locked->scheduled_tolerance_minutes, $in, $out, $adjustment,
                );
                $locked->forceFill($summary + ['clock_in_at' => $in->utc(), 'clock_out_at' => $out?->utc()])->save();

                $retainUntil = $in->addMonths(AttendancePhotos::RETENTION_MONTHS);

                $side = function (AttendanceLogType $type, ?AttendanceLog $log, ?CarbonImmutable $at, ?string $jpeg, ?UploadedFile $upload, bool $remove, string $field) use (&$newKeys, &$oldKeys, $actor, $device, $ip, $locked, $checkIn, $retainUntil) {
                    if ($at === null) {
                        if ($jpeg !== null) {
                            throw ValidationException::withMessages([$field => 'Isi waktu pulang lebih dulu sebelum mengunggah foto pulang.']);
                        }

                        if ($log !== null) {
                            $this->dropPhoto($log, $oldKeys);
                            $log->delete();
                        }

                        return;
                    }

                    if ($log === null) {
                        $log = (new AttendanceLog())->forceFill([
                            'idempotency_key' => (string) Str::uuid(),
                            'attendance_day_id' => $locked->id,
                            'employee_id' => $locked->employee_id,
                            'log_type' => $type,
                            'device_info' => $device,
                            'ip_address' => $ip,
                            'location_id' => $checkIn->location_id,
                            'recorded_by' => $actor->id,
                            'occurred_at' => $at->utc(),
                        ]);
                    } else {
                        $log->forceFill(['occurred_at' => $at->utc()]);
                    }

                    if ($jpeg !== null) {
                        $file = $this->photos->store($actor, $jpeg, $upload->getClientOriginalName(), $retainUntil);
                        $newKeys[] = $file->storage_key;

                        $this->dropPhoto($log, $oldKeys);
                        $log->photo_file_id = $file->id;
                    } elseif ($remove) {
                        $this->dropPhoto($log, $oldKeys);
                    }

                    $log->save();
                };

                $side(AttendanceLogType::CHECK_IN, $checkIn, $in, $jpegIn, $photoIn, $removeIn, 'photo_in');
                $side(AttendanceLogType::CHECK_OUT, $logs->get('pulang'), $out, $jpegOut, $photoOut, $removeOut, 'photo_out');

                $employee = Employee::listing()->where('employees.id', $locked->employee_id)->first();
                $this->overtime->sync($actor, $locked, $employee, $data);

                $after = $locked->auditSnapshot();
                $changed = array_keys(array_filter($after, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH));

                // Tidak ada yang berubah: tidak perlu mencatat audit
                if ($changed !== []) {
                    $this->audit->record($actor, AuditAction::UPDATE, $locked, Arr::only($before, $changed), Arr::only($after, $changed));
                }

                return $locked;
            });
        } catch (Throwable $e) {
            // Transaksi sudah dibatalkan; foto baru yang sempat tersimpan perlu dibersihkan sendiri
            foreach ($newKeys as $key) {
                $this->files->deleteQuietly($key);
            }

            throw $e;
        }

        // Foto lama baru dihapus setelah semuanya berhasil
        foreach ($oldKeys as $key) {
            $this->files->deleteQuietly($key);
        }

        return $result;
    }

    /** @param  list<string>  $oldKeys */
    private function dropPhoto(AttendanceLog $log, array &$oldKeys): void
    {
        $photo = $log->photo;

        if ($photo === null) {
            return;
        }

        $oldKeys[] = $photo->storage_key;
        $log->photo_file_id = null;

        if ($log->exists) {
            $log->save();
        }

        $photo->delete();
    }
}
