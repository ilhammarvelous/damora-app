<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\LeaveType;
use Illuminate\Support\Facades\DB;

trait CreatesLeaves
{
    protected function makeLeaveType(
        Company $company,
        string $name = 'Izin',
        string $category = 'izin',
        ?float $quota = 3.0,
        bool $requiresAttachment = false,
        bool $active = true,
        bool $paid = true,
    ): LeaveType {
        $type = new LeaveType();
        $type->forceFill([
            'company_id' => $company->id,
            'name' => $name,
            'category' => $category,
            'counts_toward_quota' => $quota !== null,
            'monthly_quota_days' => $quota,
            'is_paid' => $paid,
            'requires_attachment' => $requiresAttachment,
            'is_active' => $active,
        ])->save();

        return $type;
    }

    // Pengajuan langsung lewat basis data. Yang disetujui atau ditolak wajib punya pemutus dan waktunya (CHECK).
    protected function insertLeave(Company $company, int $employeeId, int $typeId, string $from, string $to, string $status, int $requesterId): int
    {
        $decided = in_array($status, ['disetujui', 'ditolak'], true);

        return DB::table('leave_requests')->insertGetId([
            'company_id' => $company->id,
            'employee_id' => $employeeId,
            'leave_type_id' => $typeId,
            'start_date' => $from,
            'end_date' => $to,
            'total_days' => 1,
            'reason' => 'Uji',
            'status' => $status,
            'requested_by' => $requesterId,
            'decided_by' => $decided ? $requesterId : null,
            'decided_at' => $decided ? now() : null,
        ]);
    }

    protected function insertAttendanceDay(Company $company, int $employeeId, string $date, string $status): int
    {
        return DB::table('attendance_days')->insertGetId([
            'company_id' => $company->id,
            'employee_id' => $employeeId,
            'work_date' => $date,
            'status' => $status,
            'late_minutes' => 0,
        ]);
    }

    /** @return array<string, string> tanggal => status */
    protected function attendanceByDate(int $employeeId): array
    {
        return DB::table('attendance_days')
            ->where('employee_id', $employeeId)
            ->orderBy('work_date')
            ->get(['work_date', 'status'])
            ->mapWithKeys(fn ($row) => [substr((string) $row->work_date, 0, 10) => $row->status])
            ->all();
    }
}
