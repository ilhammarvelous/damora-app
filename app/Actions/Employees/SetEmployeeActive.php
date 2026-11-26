<?php

namespace App\Actions\Employees;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SetEmployeeActive
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Mengubah status karyawan dan akun loginnya sekaligus.
     * Dinonaktifkan: end_date diisi hari ini (zona waktu perusahaan). Diaktifkan: end_date dikosongkan.
     */
    public function execute(User $actor, Employee $employee, bool $active): Employee
    {
        $isActive = $employee->status === AccountStatus::ACTIVE;

        if ($isActive === $active) {
            return $employee;
        }

        // Basis data menolak karyawan aktif tanpa foto wajah referensi
        if ($active && ! $employee->hasFaceReference()) {
            throw ValidationException::withMessages([
                'is_active' => 'Karyawan belum punya foto wajah referensi. Unggah foto wajah terlebih dahulu.',
            ]);
        }

        return DB::transaction(function () use ($actor, $employee, $active) {
            $oldStatus = $employee->status->value;
            $oldEndDate = $employee->end_date?->toDateString();

            $status = $active ? AccountStatus::ACTIVE : AccountStatus::INACTIVE;
            $endDate = $active ? null : $this->endDateFor($actor, $employee);

            $employee->forceFill(['status' => $status, 'end_date' => $endDate])->save();
            $employee->user->forceFill(['status' => $status])->save();

            $this->audit->record(
                $actor,
                $active ? AuditAction::ACTIVATE : AuditAction::DEACTIVATE,
                $employee,
                ['status' => $oldStatus, 'end_date' => $oldEndDate],
                ['status' => $status->value, 'end_date' => $endDate],
            );

            return $employee;
        });
    }

    // Tanggal hari ini menurut zona waktu perusahaan, tetapi tidak sebelum tanggal mulai bekerja
    private function endDateFor(User $actor, Employee $employee): string
    {
        $today = Carbon::now($actor->company->timezone)->toDateString();
        $start = $employee->start_date->toDateString();

        return $today < $start ? $start : $today;
    }
}
