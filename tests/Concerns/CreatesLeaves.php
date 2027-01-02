<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

trait CreatesLeaves
{
    protected function makeLeaveType(Company $company, string $name = 'Cuti Tahunan', int $days = 12): LeaveType
    {
        $id = DB::table('leave_types')->insertGetId(['company_id' => $company->id, 'name' => $name, 'days' => $days]);

        return LeaveType::withoutGlobalScopes()->findOrFail($id);
    }

    // Pengajuan langsung ke basis data (tanpa hari izin di kehadiran; pakai markLeaveDays untuk itu)
    protected function insertLeave(Company $company, int $employeeId, int $typeId, string $from, string $to, string $status = 'menunggu', ?int $userId = null, string $kind = 'cuti', ?string $label = null): int
    {
        $userId ??= (int) DB::table('users')->where('company_id', $company->id)->value('id');
        $decided = in_array($status, ['disetujui', 'ditolak'], true);

        return DB::table('leave_requests')->insertGetId([
            'company_id' => $company->id,
            'employee_id' => $employeeId,
            'kind' => $kind,
            'leave_type_id' => $kind === 'cuti' ? $typeId : null,
            'absence_label' => $label ?? ($kind === 'cuti' ? (string) DB::table('leave_types')->where('id', $typeId)->value('name') : 'Sakit'),
            'start_date' => $from,
            'end_date' => $to,
            'total_days' => (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1,
            'status' => $status,
            'requested_by' => $userId,
            'decided_by' => $decided ? $userId : null,
            'decided_at' => $decided ? now() : null,
        ]);
    }

    /** @param  list<string>  $dates */
    protected function markLeaveDays(Company $company, int $leaveId, int $employeeId, array $dates): void
    {
        foreach ($dates as $date) {
            DB::table('attendance_days')->insert([
                'company_id' => $company->id, 'employee_id' => $employeeId, 'work_date' => $date,
                'status' => 'izin', 'late_minutes' => 0, 'leave_request_id' => $leaveId,
            ]);
        }
    }
}
