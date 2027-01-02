<?php

namespace App\Actions\LeaveRequests;

use App\Enums\AuditAction;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteLeaveRequest
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FileStorage $files,
    ) {}

    /**
     * Hanya pengajuan yang masih Diajukan. Yang sudah diputuskan tetap sebagai riwayat.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, LeaveRequest $leave): void
    {
        $key = null;

        DB::transaction(function () use ($actor, $leave, &$key) {
            $locked = LeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['leave_request' => 'Hanya pengajuan yang masih diajukan yang bisa dihapus. Yang sudah diputuskan tetap sebagai riwayat.']);
            }

            $snapshot = $locked->auditSnapshot();
            $file = $locked->attachment;

            $locked->delete(); // riwayat persetujuannya ikut terhapus

            if ($file !== null) {
                $key = $file->storage_key;
                $file->delete();
            }

            $this->audit->record($actor, AuditAction::DELETE, $locked, old: $snapshot);
        });

        $this->files->deleteQuietly($key);
    }
}
