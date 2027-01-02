<?php

namespace App\Actions\LeaveTypes;

use App\Enums\AuditAction;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteLeaveType
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws ValidationException */
    public function execute(User $actor, LeaveType $type): void
    {
        try {
            DB::transaction(function () use ($actor, $type) {
                DB::table('leave_types')->where('id', $type->id)->lockForUpdate()->first();

                if (($reason = $type->deleteBlockedReason()) !== null) {
                    throw ValidationException::withMessages(['leave_type' => $reason]);
                }

                $snapshot = $type->auditSnapshot();

                $type->delete();

                $this->audit->record($actor, AuditAction::DELETE, $type, old: $snapshot);
            });
        } catch (QueryException $e) {
            // Pengaman terakhir bila pengajuan baru merujuk jenis ini tepat saat dihapus
            if (in_array($e->getCode(), ['23503', '23001'], true)) {
                throw ValidationException::withMessages(['leave_type' => 'Jenis cuti masih dipakai pengajuan sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
