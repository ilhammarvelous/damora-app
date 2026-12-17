<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RemoveWorkScheduleEmployee
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws ValidationException */
    public function execute(User $actor, WorkSchedule $schedule, Employee $employee): void
    {
        DB::transaction(function () use ($actor, $schedule, $employee) {
            DB::table('work_schedules')->where('id', $schedule->id)->lockForUpdate()->first();

            $updated = DB::table('employees')->where('id', $employee->id)->where('work_schedule_id', $schedule->id)
                ->update(['work_schedule_id' => null, 'updated_at' => now()]);

            if ($updated === 0) {
                throw ValidationException::withMessages(['employee' => 'Karyawan ini tidak memakai jam kerja tersebut.']);
            }

            $this->audit->record($actor, AuditAction::UPDATE, $schedule, old: ['removed_employee_ids' => [(int) $employee->id]], reason: 'Karyawan dikeluarkan dari jam kerja.');
        });
    }
}
