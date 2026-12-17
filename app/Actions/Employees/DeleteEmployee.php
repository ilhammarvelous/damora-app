<?php

namespace App\Actions\Employees;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteEmployee
{
    private const SQLSTATE_FOREIGN_KEY_VIOLATION = '23503';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FileStorage $files,
    ) {}

    /**
     * Hanya karyawan nonaktif yang belum punya riwayat. Data pengaturannya ikut dihapus;
     * riwayat (absensi, izin, lembur, penugasan, gaji) ditahan oleh kunci tamu basis data.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Employee $employee): void
    {
        $photoKey = null;

        try {
            DB::transaction(function () use ($actor, $employee, &$photoKey) {
                DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();
                $employee->refresh();

                if ($employee->status === AccountStatus::ACTIVE) {
                    throw ValidationException::withMessages(['employee' => 'Nonaktifkan karyawan terlebih dahulu sebelum menghapusnya.']);
                }

                $snapshot = $employee->auditSnapshot();
                $account = $employee->user;
                $photo = $employee->photo;

                foreach (['employee_shifts', 'shift_submission_entries', 'location_employees', 'employee_pay_rates'] as $table) {
                    DB::table($table)->where('employee_id', $employee->id)->delete();
                }

                $employee->delete();
                $account->delete();

                if ($photo !== null) {
                    $photoKey = $photo->storage_key;
                    $photo->delete();
                }

                $this->audit->record($actor, AuditAction::DELETE, $employee, old: $snapshot);
            });
        } catch (QueryException $e) {
            // 23503 = foreign_key_violation, 23001 = restrict_violation (dipakai ON DELETE RESTRICT)
            if (in_array($e->getCode(), [self::SQLSTATE_FOREIGN_KEY_VIOLATION, '23001'], true)) {
                throw ValidationException::withMessages([
                    'employee' => 'Karyawan sudah punya riwayat (absensi, izin, lembur, atau gaji) sehingga tidak bisa dihapus. Biarkan karyawan tetap nonaktif.',
                ]);
            }

            throw $e;
        }

        $this->files->deleteQuietly($photoKey);
    }
}
