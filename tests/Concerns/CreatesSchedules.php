<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeGroup;
use App\Models\Holiday;
use App\Models\ScheduleAssignment;
use App\Models\WorkSchedule;
use App\Services\Schedule\AttendanceLock;
use Illuminate\Support\Facades\DB;

trait CreatesSchedules
{
    protected function makeShift(
        Company $company,
        string $name = 'Shift',
        string $in = '08:00',
        string $out = '16:00',
        array $workDays = [1, 2, 3, 4, 5],
        bool $default = false,
        bool $active = true,
    ): WorkSchedule {
        $schedule = new WorkSchedule();
        $schedule->forceFill([
            'company_id' => $company->id,
            'name' => $name,
            'clock_in_time' => $in.':00',
            'clock_out_time' => $out.':00',
            'crosses_midnight' => $out < $in,
            'is_default' => false,
            'is_active' => $active,
        ])->save();
        $schedule->syncWorkDays($workDays);

        if ($default) {
            $schedule->makeDefault();
        }

        return $schedule->refresh();
    }

    protected function makeGroup(Company $company, string $name = 'Gudang'): EmployeeGroup
    {
        $group = new EmployeeGroup();
        $group->forceFill(['company_id' => $company->id, 'name' => $name])->save();

        return $group;
    }

    protected function addMember(int $groupId, int $employeeId): void
    {
        DB::table('employee_group_members')->insert(['group_id' => $groupId, 'employee_id' => $employeeId]);
    }

    protected function makeHoliday(Company $company, string $date, string $name = 'Libur'): Holiday
    {
        $holiday = new Holiday();
        $holiday->forceFill(['company_id' => $company->id, 'holiday_date' => $date, 'name' => $name])->save();

        return $holiday;
    }

    protected function makeAssignment(Company $company, WorkSchedule $schedule, ?int $employeeId, ?int $groupId, string $from, ?string $until = null): ScheduleAssignment
    {
        $assignment = new ScheduleAssignment();
        $assignment->forceFill([
            'company_id' => $company->id,
            'schedule_id' => $schedule->id,
            'employee_id' => $employeeId,
            'group_id' => $groupId,
            'effective_from' => $from,
            'effective_until' => $until,
        ])->save();

        return $assignment;
    }

    protected function employeeModel(int $id): Employee
    {
        return Employee::withoutGlobalScopes()->listing()->findOrFail($id);
    }

    // Menggantikan pembacaan attendance_days: $locked untuk hasAttendance, $map untuk lockedMap
    protected function mockAttendanceLock(bool $locked = false, array $map = []): void
    {
        $this->mock(AttendanceLock::class, function ($mock) use ($locked, $map) {
            $mock->shouldReceive('hasAttendance')->andReturn($locked);
            $mock->shouldReceive('lockedMap')->andReturn($map);
        });
    }
}
