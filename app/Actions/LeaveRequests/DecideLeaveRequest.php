<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Enums\LeaveRequestStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Leave\LeaveAttendanceMarker;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\Leave\LeaveQuota;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class DecideLeaveRequest
{
    public const APPROVE = 'approve';
    public const REJECT = 'reject';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaveDayCalculator $calculator,
        private readonly LeaveAttendanceMarker $marker,
        private readonly LeaveQuota $quota,
    ) {}

    /**
     * Hari kerja dihitung ulang saat disetujui, karena roster atau hari libur bisa berubah sejak pengajuan dibuat.
     *
     * @return array{leave: LeaveRequest, warning: string}
     *
     * @throws ValidationException
     */
    public function execute(User $actor, LeaveRequest $leaveRequest, string $decision, ?string $note): array
    {
        if (! in_array($decision, [self::APPROVE, self::REJECT], true)) {
            throw new InvalidArgumentException('Keputusan harus approve atau reject.');
        }

        $note = filled($note) ? trim((string) $note) : null;

        return DB::transaction(function () use ($actor, $leaveRequest, $decision, $note) {
            // Kunci baris agar dua keputusan bersamaan tidak saling menimpa
            $leave = LeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();

            if (! $leave->isPending()) {
                throw ValidationException::withMessages(['leave_request' => 'Pengajuan ini sudah diputuskan atau dibatalkan.']);
            }

            if ($decision === self::REJECT) {
                $leave->forceFill([
                    'status' => LeaveRequestStatus::REJECTED,
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'decision_note' => $note,
                ])->save();

                $this->audit->record(
                    $actor,
                    AuditAction::REJECT,
                    $leave,
                    ['status' => LeaveRequestStatus::PENDING->value],
                    ['status' => LeaveRequestStatus::REJECTED->value],
                    $note,
                );

                return ['leave' => $leave, 'warning' => ''];
            }

            $employee = Employee::listing()
                ->where('employees.company_id', $actor->company_id)
                ->find($leave->employee_id);

            if ($employee === null || $employee->status !== AccountStatus::ACTIVE) {
                throw ValidationException::withMessages(['leave_request' => 'Karyawan sudah nonaktif sehingga pengajuan tidak bisa disetujui. Tolak atau batalkan pengajuan ini.']);
            }

            $days = $this->calculator->workDays($employee, $leave->start_date->toDateString(), $leave->end_date->toDateString());

            if ($days === []) {
                throw ValidationException::withMessages(['leave_request' => 'Rentang tanggal tidak lagi berisi hari kerja karyawan. Tolak atau batalkan pengajuan ini.']);
            }

            $type = LeaveType::query()->where('company_id', $actor->company_id)->find($leave->leave_type_id);
            $warning = $type === null ? '' : $this->quota->warningFor($type, (int) $employee->id, array_column($days, 'date'), $leave->id);

            $this->marker->mark($leave, $days); // gagal bila tanggalnya sudah punya catatan absensi

            $oldTotal = (float) $leave->total_days;

            $leave->forceFill([
                'total_days' => count($days),
                'status' => LeaveRequestStatus::APPROVED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();

            $this->audit->record(
                $actor,
                AuditAction::APPROVE,
                $leave,
                ['status' => LeaveRequestStatus::PENDING->value, 'total_days' => $oldTotal],
                ['status' => LeaveRequestStatus::APPROVED->value, 'total_days' => (float) count($days)],
                $note,
            );

            return ['leave' => $leave, 'warning' => $warning];
        });
    }
}
