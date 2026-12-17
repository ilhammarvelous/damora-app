<?php

namespace App\Actions\Positions;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AddPositionEmployees
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Memberi jabatan kepada karyawan. Yang sudah memegang jabatan ini dilewati;
     * yang memegang jabatan lain ditolak (keluarkan dulu dari jabatan lama).
     *
     * @param  list<int|string>  $employeeIds
     * @return int jumlah karyawan yang benar-benar ditambahkan
     *
     * @throws ValidationException
     */
    public function execute(User $actor, Position $position, array $employeeIds): int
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
                'employee_ids' => 'Karyawan nonaktif tidak bisa diberi jabatan: '.$inactive->pluck('full_name')->take(3)->implode(', ').'.',
            ]);
        }

        return DB::transaction(function () use ($actor, $position, $ids, $employees) {
            DB::table('positions')->where('id', $position->id)->lockForUpdate()->first();

            // Kunci baris karyawan, lalu baca jabatannya saat ini
            $current = DB::table('employees')->whereIn('id', $ids->all())->orderBy('id')->lockForUpdate()->pluck('position_id', 'id');

            $elsewhere = $ids->filter(fn (int $id) => $current->get($id) !== null && (int) $current->get($id) !== (int) $position->id);
            if ($elsewhere->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'employee_ids' => 'Sudah memegang jabatan lain: '.$elsewhere->map(fn (int $id) => $employees[$id]->full_name)->take(3)->implode(', ').'. Keluarkan dari jabatan lama terlebih dahulu.',
                ]);
            }

            $toAdd = $ids->filter(fn (int $id) => $current->get($id) === null)->values();

            if ($toAdd->isEmpty()) {
                return 0;
            }

            $updated = DB::table('employees')
                ->whereIn('id', $toAdd->all())
                ->whereNull('position_id')
                ->update(['position_id' => $position->id, 'updated_at' => now()]);

            $this->audit->record(
                $actor,
                AuditAction::UPDATE,
                $position,
                new: ['added_employee_ids' => $toAdd->all()],
                reason: 'Penempatan karyawan pada jabatan.',
            );

            return $updated;
        });
    }
}
