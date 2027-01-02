<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AuditAction;
use App\Enums\LeaveEventAction;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Leave\LeaveAttendanceMarker;
use App\Services\Leave\LeaveEvents;
use App\Support\CompanyTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CancelLeaveRequest
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaveAttendanceMarker $marker,
        private readonly LeaveEvents $events,
    ) {}

    /**
     * Membatalkan pengajuan yang sudah disetujui. Hari izin yang belum tiba dihapus dari kehadiran;
     * hari yang sudah lewat menjadi alpa. Alasan wajib.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, LeaveRequest $leave, string $reason): LeaveRequest
    {
        return DB::transaction(function () use ($actor, $leave, $reason) {
            $locked = LeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== LeaveRequestStatus::APPROVED) {
                throw ValidationException::withMessages(['leave_request' => 'Hanya pengajuan yang sudah disetujui yang bisa dibatalkan.']);
            }

            $this->marker->clear($locked, CompanyTime::today($actor->company->timezone));

            $locked->forceFill(['status' => LeaveRequestStatus::CANCELLED, 'decision_note' => trim($reason)])->save();

            $this->events->record($locked, $actor, LeaveEventAction::CANCELLED, $reason);
            $this->audit->record($actor, AuditAction::CANCEL, $locked, ['status' => LeaveRequestStatus::APPROVED->value], ['status' => LeaveRequestStatus::CANCELLED->value], trim($reason));

            return $locked;
        });
    }
}
