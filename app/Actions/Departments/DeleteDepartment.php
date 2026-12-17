<?php

namespace App\Actions\Departments;

use App\Enums\AuditAction;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteDepartment
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, Department $department): void
    {
        try {
            DB::transaction(function () use ($actor, $department) {
                DB::table('departments')->where('id', $department->id)->lockForUpdate()->first();

                $reason = $department->deleteBlockedReason();

                if ($reason !== null) {
                    throw ValidationException::withMessages(['department' => $reason]);
                }

                $snapshot = $department->auditSnapshot();

                $department->delete();

                $this->audit->record($actor, AuditAction::DELETE, $department, old: $snapshot);
            });
        } catch (QueryException $e) {
            // Pengaman terakhir bila karyawan terhubung tepat saat dihapus
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages(['department' => 'Departemen masih dipakai karyawan sehingga tidak bisa dihapus.']);
            }

            throw $e;
        }
    }
}
