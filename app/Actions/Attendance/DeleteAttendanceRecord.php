<?php

namespace App\Actions\Attendance;

use App\Enums\AuditAction;
use App\Models\AttendanceDay;
use App\Models\User;
use App\Models\OvertimeRecord;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\Payroll\PayrollLock;
use App\Services\Attendance\LinkedOvertime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteAttendanceRecord
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FileStorage $files,
        private readonly PayrollLock $payroll,
        private readonly LinkedOvertime $overtime,
    ) {}

    /**
     * Menghapus kehadiran beserta catatan masuk, pulang, dan fotonya. Baris izin dikelola di menu Izin.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, AttendanceDay $day): void
    {
        $keys = [];

        DB::transaction(function () use ($actor, $day, &$keys) {
            $locked = AttendanceDay::query()->whereKey($day->id)->lockForUpdate()->firstOrFail();

            if ($locked->isLeave()) {
                throw ValidationException::withMessages(['attendance' => 'Hari izin dikelola di menu Izin. Batalkan izinnya di sana.']);
            }

            $logs = $locked->logs()->with('photo')->get();

            if ($logs->isEmpty()) {
                throw ValidationException::withMessages(['attendance' => 'Data ini tidak punya catatan masuk atau pulang untuk dihapus.']);
            }

            $this->payroll->assertEffectiveAfterFinal((int) $locked->company_id, $locked->work_date->toDateString(), 'attendance');

            // Lembur yang dicatat bersama kehadiran ini ikut dihapus, kecuali sudah masuk perhitungan gaji
            $linked = OvertimeRecord::query()->where('attendance_day_id', $locked->id)->lockForUpdate()->first();

            if ($linked !== null) {
                $this->overtime->remove($actor, $linked, 'attendance');
            }

            $snapshot = $locked->auditSnapshot();

            foreach ($logs as $log) {
                $photo = $log->photo;
                $log->delete();

                if ($photo !== null) {
                    $keys[] = $photo->storage_key;
                    $photo->delete();
                }
            }

            $locked->delete();

            $this->audit->record($actor, AuditAction::DELETE, $locked, old: $snapshot);
        });

        foreach ($keys as $key) {
            $this->files->deleteQuietly($key);
        }
    }
}
