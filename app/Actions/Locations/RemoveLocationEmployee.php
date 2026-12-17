<?php

namespace App\Actions\Locations;

use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RemoveLocationEmployee
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Mengeluarkan karyawan dari kantor. Riwayat absensinya tidak terpengaruh.
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Location $location, Employee $employee): void
    {
        DB::transaction(function () use ($actor, $location, $employee) {
            DB::table('locations')->where('id', $location->id)->lockForUpdate()->first();

            $deleted = DB::table('location_employees')
                ->where('location_id', $location->id)
                ->where('employee_id', $employee->id)
                ->delete();

            if ($deleted === 0) {
                throw ValidationException::withMessages(['employee' => 'Karyawan ini tidak ditempatkan di kantor tersebut.']);
            }

            $this->audit->record(
                $actor,
                AuditAction::UPDATE,
                $location,
                old: ['removed_employee_ids' => [(int) $employee->id]],
                reason: 'Karyawan dikeluarkan dari kantor.',
            );
        });
    }
}
