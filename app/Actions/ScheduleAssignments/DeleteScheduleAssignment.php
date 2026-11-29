<?php

namespace App\Actions\ScheduleAssignments;

use App\Enums\AuditAction;
use App\Models\ScheduleAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Schedule\AttendanceLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteScheduleAssignment
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceLock $lock,
    ) {}

    public function execute(User $actor, ScheduleAssignment $assignment): void
    {
        $from = $assignment->effective_from->toDateString();
        $until = $assignment->effective_until?->toDateString();

        if ($this->lock->hasAttendance($assignment->affectedEmployeeIds(), $from, $until)) {
            throw ValidationException::withMessages([
                'assignment' => 'Sudah ada absensi pada rentang penerapan ini, sehingga tidak bisa dihapus. Akhiri penerapan pada tanggal yang diinginkan.',
            ]);
        }

        DB::transaction(function () use ($actor, $assignment) {
            $snapshot = $assignment->auditSnapshot();

            $assignment->delete();

            $this->audit->record($actor, AuditAction::DELETE, $assignment, old: $snapshot);
        });
    }
}
