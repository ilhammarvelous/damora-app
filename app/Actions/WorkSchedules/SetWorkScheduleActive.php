<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SetWorkScheduleActive
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, WorkSchedule $schedule, bool $active): WorkSchedule
    {
        if ($schedule->is_active === $active) {
            return $schedule;
        }

        if (! $active) {
            if ($schedule->is_default) {
                throw ValidationException::withMessages([
                    'is_active' => 'Shift default tidak bisa dinonaktifkan. Jadikan shift lain sebagai default terlebih dahulu.',
                ]);
            }

            if ($this->isStillInUse($actor, $schedule)) {
                throw ValidationException::withMessages([
                    'is_active' => 'Shift ini masih dipakai penerapan shift atau roster yang berlaku. Alihkan karyawan ke shift lain terlebih dahulu.',
                ]);
            }
        }

        return DB::transaction(function () use ($actor, $schedule, $active) {
            $schedule->forceFill(['is_active' => $active])->save();

            $this->audit->record(
                $actor,
                $active ? AuditAction::ACTIVATE : AuditAction::DEACTIVATE,
                $schedule,
                ['is_active' => ! $active],
                ['is_active' => $active],
            );

            return $schedule;
        });
    }

    // Dipakai penerapan yang belum berakhir, atau roster dari hari ini ke depan (zona waktu perusahaan)
    private function isStillInUse(User $actor, WorkSchedule $schedule): bool
    {
        $today = Carbon::now($actor->company->timezone)->toDateString();

        return $schedule->assignments()->notEndedBefore($today)->exists()
            || $schedule->rosters()->where('work_date', '>=', $today)->exists();
    }
}
