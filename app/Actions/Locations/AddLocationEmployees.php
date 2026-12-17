<?php

namespace App\Actions\Locations;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AddLocationEmployees
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Menempatkan karyawan di kantor. Karyawan yang sudah ditempatkan dilewati.
     * Satu karyawan boleh ditempatkan di beberapa kantor.
     *
     * @param  list<int|string>  $employeeIds
     * @return int jumlah karyawan yang benar-benar ditambahkan
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Location $location, array $employeeIds): int
    {
        $companyId = (int) $actor->company_id;
        $ids = collect($employeeIds)->map(fn ($id) => (int) $id)->unique()->values();

        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employees = Employee::listing()
            ->where('employees.company_id', $companyId)
            ->whereIn('employees.id', $ids)
            ->get()
            ->keyBy('id');

        if ($employees->count() !== $ids->count()) {
            throw ValidationException::withMessages(['employee_ids' => 'Ada karyawan yang tidak ditemukan.']);
        }

        $inactive = $employees->filter(fn (Employee $e) => $e->status !== AccountStatus::ACTIVE);
        if ($inactive->isNotEmpty()) {
            throw ValidationException::withMessages([
                'employee_ids' => 'Karyawan nonaktif tidak bisa ditempatkan: '.$inactive->pluck('full_name')->take(3)->implode(', ').'.',
            ]);
        }

        return DB::transaction(function () use ($actor, $companyId, $location, $ids) {
            DB::table('locations')->where('id', $location->id)->lockForUpdate()->first();

            $existing = DB::table('location_employees')
                ->where('location_id', $location->id)
                ->whereIn('employee_id', $ids->all())
                ->pluck('employee_id')
                ->map(fn ($id) => (int) $id);

            $toAdd = $ids->diff($existing)->values();

            if ($toAdd->isEmpty()) {
                return 0;
            }

            $now = now();

            DB::table('location_employees')->insert(
                $toAdd->map(fn (int $id) => [
                    'location_id' => $location->id,
                    'employee_id' => $id,
                    'company_id' => $companyId, // selalu dari pengguna yang login
                    'created_by' => $actor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all(),
            );

            $this->audit->record(
                $actor,
                AuditAction::UPDATE,
                $location,
                new: ['added_employee_ids' => $toAdd->all()],
                reason: 'Penempatan karyawan di kantor.',
            );

            return $toAdd->count();
        });
    }
}
