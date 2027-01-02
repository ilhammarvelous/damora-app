<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AuditAction;
use App\Enums\LeaveEventAction;
use App\Enums\LeaveKind;
use App\Enums\LeaveRequestStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Leave\LeaveAttendanceMarker;
use App\Services\Leave\LeaveBalance;
use App\Services\Leave\LeaveEvents;
use App\Services\Leave\LeaveRequestRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DecideLeaveRequest
{
    public const DIRECT_APPROVAL_NOTE = 'Persetujuan langsung oleh owner perusahaan';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaveRequestRules $rules,
        private readonly LeaveAttendanceMarker $marker,
        private readonly LeaveBalance $balance,
        private readonly LeaveEvents $events,
    ) {}

    /**
     * Menyetujui: hari kerja dihitung ulang (libur atau jadwal bisa berubah sejak pengajuan), lalu hari izin
     * tercatat di kehadiran. Mengembalikan peringatan hak atau kuota (kosong bila tidak ada).
     *
     * @throws ValidationException
     */
    public function approve(User $actor, LeaveRequest $leave, ?string $note): string
    {
        return DB::transaction(function () use ($actor, $leave, $note) {
            $locked = $this->lock($leave);
            $employee = Employee::listing()->where('employees.id', $locked->employee_id)->firstOrFail();

            DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();

            if ($employee->status->value !== 'aktif') {
                throw ValidationException::withMessages(['leave_request' => 'Karyawan sudah nonaktif. Tolak pengajuan ini bila tidak berlaku lagi.']);
            }

            $days = $this->rules->days($employee, $locked->start_date->toDateString(), $locked->end_date->toDateString());
            $dates = array_column($days, 'date');

            $this->marker->assertFree((int) $employee->id, $dates, 'leave_request');

            $locked->forceFill([
                'total_days' => count($days),
                'status' => LeaveRequestStatus::APPROVED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $this->text($note),
            ])->save();

            $this->marker->mark($locked, $days);

            $this->events->record($locked, $actor, LeaveEventAction::APPROVED, $this->text($note) ?? self::DIRECT_APPROVAL_NOTE);
            $this->audit->record($actor, AuditAction::APPROVE, $locked, ['status' => LeaveRequestStatus::PENDING->value], ['status' => LeaveRequestStatus::APPROVED->value], $this->text($note));

            return $this->balance->warnings((int) $locked->company_id, (int) $employee->id, $locked->kind, $locked->leaveType, $dates, $locked->id);
        });
    }

    /** @throws ValidationException */
    public function reject(User $actor, LeaveRequest $leave, string $note): void
    {
        DB::transaction(function () use ($actor, $leave, $note) {
            $locked = $this->lock($leave);

            $locked->forceFill([
                'status' => LeaveRequestStatus::REJECTED,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $this->text($note),
            ])->save();

            $this->events->record($locked, $actor, LeaveEventAction::REJECTED, $this->text($note));
            $this->audit->record($actor, AuditAction::REJECT, $locked, ['status' => LeaveRequestStatus::PENDING->value], ['status' => LeaveRequestStatus::REJECTED->value], $this->text($note));
        });
    }

    private function lock(LeaveRequest $leave): LeaveRequest
    {
        $locked = LeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isPending()) {
            throw ValidationException::withMessages(['leave_request' => 'Pengajuan ini sudah diputuskan.']);
        }

        return $locked;
    }

    private function text(?string $note): ?string
    {
        return filled($note) ? trim((string) $note) : null;
    }
}
