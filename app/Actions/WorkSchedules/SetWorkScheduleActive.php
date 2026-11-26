<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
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

        if (! $active && $schedule->is_default) {
            throw ValidationException::withMessages([
                'is_active' => 'Shift default tidak bisa dinonaktifkan. Jadikan shift lain sebagai default terlebih dahulu.',
            ]);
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
}
