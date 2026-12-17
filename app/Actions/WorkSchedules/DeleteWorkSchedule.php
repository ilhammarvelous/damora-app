<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteWorkSchedule
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, WorkSchedule $schedule): void
    {
        try {
            DB::transaction(function () use ($actor, $schedule) {
                DB::table('work_schedules')->where('id', $schedule->id)->lockForUpdate()->first();

                $reason = $schedule->deleteBlockedReason();

                if ($reason === null && (
                    DB::table('employee_shifts')->where('work_schedule_id', $schedule->id)->exists()
                    || DB::table('shift_submission_entries')->where('work_schedule_id', $schedule->id)->exists()
                )) {
                    $reason = 'Jam kerja sudah dipakai jadwal shift atau pengajuan jadwal sehingga riwayatnya harus tetap ada.';
                }

                if ($reason !== null) {
                    throw ValidationException::withMessages(['work_schedule' => $reason]);
                }

                $snapshot = $schedule->auditSnapshot();

                $schedule->delete(); // baris harinya ikut terhapus (cascade)

                $this->audit->record($actor, AuditAction::DELETE, $schedule, old: $snapshot);
            });
        } catch (QueryException $e) {
            // Pengaman terakhir bila data lain (mis. absensi) merujuk jam kerja ini
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages(['work_schedule' => 'Jam kerja masih dipakai data lain sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
