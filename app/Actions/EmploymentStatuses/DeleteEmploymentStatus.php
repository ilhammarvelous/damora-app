<?php

namespace App\Actions\EmploymentStatuses;

use App\Enums\AuditAction;
use App\Models\EmploymentStatus;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteEmploymentStatus
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, EmploymentStatus $status): void
    {
        try {
            DB::transaction(function () use ($actor, $status) {
                DB::table('employment_statuses')->where('id', $status->id)->lockForUpdate()->first();

                $reason = $status->deleteBlockedReason();

                if ($reason !== null) {
                    throw ValidationException::withMessages(['employment_status' => $reason]);
                }

                $snapshot = $status->auditSnapshot();

                $status->delete();

                $this->audit->record($actor, AuditAction::DELETE, $status, old: $snapshot);
            });
        } catch (QueryException $e) {
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages(['employment_status' => 'Status karyawan masih dipakai karyawan sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
