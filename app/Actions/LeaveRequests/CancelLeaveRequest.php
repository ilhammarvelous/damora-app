<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AuditAction;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Leave\LeaveAttendanceMarker;
use App\Support\CompanyTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CancelLeaveRequest
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LeaveAttendanceMarker $marker,
    ) {}

    /**
     * Membatalkan pengajuan yang menunggu atau sudah disetujui. Penanda hari izin dibersihkan.
     * Pembatalan izin pada periode gaji yang sudah final ditolak setelah modul penggajian ada.
     */
    public function execute(User $actor, LeaveRequest $leaveRequest, string $reason): LeaveRequest
    {
        return DB::transaction(function () use ($actor, $leaveRequest, $reason) {
            $leave = LeaveRequest::query()->whereKey($leaveRequest->id)->lockForUpdate()->firstOrFail();

            if (! $leave->status->isActive()) {
                throw ValidationException::withMessages(['leave_request' => 'Pengajuan yang sudah ditolak atau dibatalkan tidak bisa dibatalkan.']);
            }

            $old = $leave->status;

            if ($old === LeaveRequestStatus::APPROVED) {
                $this->marker->clear($leave, CompanyTime::today($actor->company->timezone));
            }

            $leave->forceFill(['status' => LeaveRequestStatus::CANCELLED])->save();

            $this->audit->record(
                $actor,
                AuditAction::CANCEL,
                $leave,
                ['status' => $old->value],
                ['status' => LeaveRequestStatus::CANCELLED->value],
                trim($reason),
            );

            return $leave;
        });
    }
}
