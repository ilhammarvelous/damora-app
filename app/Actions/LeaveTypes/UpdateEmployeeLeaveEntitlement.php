<?php

namespace App\Actions\LeaveTypes;

use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

final class UpdateEmployeeLeaveEntitlement
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** $days kosong (null): karyawan kembali mengikuti hak cuti bawaan perusahaan. */
    public function execute(User $actor, Employee $employee, ?int $days): void
    {
        DB::transaction(function () use ($actor, $employee, $days) {
            $current = DB::table('employees')->where('id', $employee->id)->lockForUpdate()->value('annual_leave_days');
            $before = $current === null ? null : (int) $current;

            // Tidak ada yang berubah: tidak perlu menyimpan atau mencatat audit
            if ($before === $days) {
                return;
            }

            DB::table('employees')->where('id', $employee->id)->update(['annual_leave_days' => $days, 'updated_at' => now()]);

            $this->audit->record($actor, AuditAction::UPDATE, $employee, ['annual_leave_days' => $before], ['annual_leave_days' => $days], 'Hak cuti tahunan diubah.');
        });
    }
}
