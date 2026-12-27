<?php

namespace App\Services\Attendance;

use App\Actions\Overtime\CreateOvertimeRecord;
use App\Actions\Overtime\DecideOvertimeRecord;
use App\Actions\Overtime\UpdateOvertimeRecord;
use App\Enums\AuditAction;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\OvertimeRecord;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Lembur yang dicatat lewat form kehadiran: langsung disetujui, terhubung ke satu hari kehadiran,
 * dan bisa diubah atau dikosongkan dari form yang sama.
 */
class LinkedOvertime
{
    public const DEFAULT_REASON = 'Lembur dicatat bersama kehadiran.';

    public function __construct(
        private readonly CreateOvertimeRecord $create,
        private readonly DecideOvertimeRecord $decide,
        private readonly UpdateOvertimeRecord $update,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Isian lembur tidak dikirim: tidak disentuh. Keduanya kosong: lembur terhubung dihapus.
     * Keduanya terisi: dibuat (langsung disetujui) atau diubah.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function sync(User $actor, AttendanceDay $day, Employee $employee, array $data): void
    {
        if (! array_key_exists('overtime_starts_at', $data) && ! array_key_exists('overtime_ends_at', $data)) {
            return;
        }

        $start = $data['overtime_starts_at'] ?? null;
        $end = $data['overtime_ends_at'] ?? null;
        $reason = $data['overtime_reason'] ?? null;
        $linked = OvertimeRecord::query()->where('attendance_day_id', $day->id)->lockForUpdate()->first();

        try {
            if (blank($start) && blank($end)) {
                if ($linked !== null) {
                    $this->remove($actor, $linked, 'overtime_starts_at');
                }

                return;
            }

            if (blank($start) || blank($end)) {
                throw ValidationException::withMessages([blank($start) ? 'starts_at' : 'ends_at' => 'Isi waktu mulai dan selesai lembur, atau kosongkan keduanya.']);
            }

            if ($linked !== null) {
                $this->update->execute($actor, $linked, (string) $start, (string) $end, $reason);

                return;
            }

            $record = $this->create->execute($actor, [
                'employee_id' => $employee->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'reason' => filled($reason) ? $reason : self::DEFAULT_REASON,
                'attendance_day_id' => $day->id,
            ], null);

            $this->decide->approve($actor, $record, 'Dicatat langsung oleh owner bersama kehadiran.');
        } catch (ValidationException $e) {
            $map = ['starts_at' => 'overtime_starts_at', 'ends_at' => 'overtime_ends_at', 'reason' => 'overtime_reason'];
            $errors = [];

            foreach ($e->errors() as $key => $messages) {
                $errors[$map[$key] ?? 'overtime_starts_at'] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /** @throws ValidationException */
    public function remove(User $actor, OvertimeRecord $record, string $errorKey): void
    {
        if ($record->payroll_item_id !== null) {
            throw ValidationException::withMessages([$errorKey => 'Lembur yang terhubung sudah masuk perhitungan gaji sehingga tidak bisa dihapus.']);
        }

        $snapshot = $record->auditSnapshot();

        $record->delete();

        $this->audit->record($actor, AuditAction::DELETE, $record, old: $snapshot, reason: 'Lembur terhubung dihapus dari kehadiran.');
    }
}
