<?php

namespace App\Actions\EmployeeGroups;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\EmployeeGroup;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SyncEmployeeGroupMembers
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Menyamakan anggota kelompok dengan daftar lengkap yang dikirim.
     * Karyawan baru harus aktif; karyawan nonaktif yang sudah menjadi anggota boleh tetap atau dikeluarkan.
     *
     * @param  list<int|string>  $employeeIds
     */
    public function execute(User $actor, EmployeeGroup $group, array $employeeIds): EmployeeGroup
    {
        $ids = collect($employeeIds)->map(fn ($id) => (int) $id)->unique()->values();

        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employees = Employee::query()
            ->where('company_id', $actor->company_id)
            ->whereIn('id', $ids)
            ->get(['id', 'status'])
            ->keyBy('id');

        if ($employees->count() !== $ids->count()) {
            throw ValidationException::withMessages(['employee_ids' => 'Ada karyawan yang tidak ditemukan.']);
        }

        return DB::transaction(function () use ($actor, $group, $ids, $employees) {
            $current = DB::table('employee_group_members')
                ->where('group_id', $group->id)
                ->lockForUpdate()
                ->pluck('employee_id')
                ->map(fn ($id) => (int) $id);

            $toAdd = $ids->diff($current)->values();
            $toRemove = $current->diff($ids)->values();

            if ($toAdd->isEmpty() && $toRemove->isEmpty()) {
                return $group;
            }

            $inactiveNew = $toAdd->filter(fn (int $id) => $employees[$id]->status !== AccountStatus::ACTIVE);
            if ($inactiveNew->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'employee_ids' => 'Karyawan nonaktif tidak bisa ditambahkan ke kelompok.',
                ]);
            }

            if ($toRemove->isNotEmpty()) {
                DB::table('employee_group_members')
                    ->where('group_id', $group->id)
                    ->whereIn('employee_id', $toRemove->all())
                    ->delete();
            }

            if ($toAdd->isNotEmpty()) {
                $now = now();
                $joinedOn = Carbon::now($actor->company->timezone)->toDateString();

                DB::table('employee_group_members')->insert(
                    $toAdd->map(fn (int $id) => [
                        'group_id' => $group->id,
                        'employee_id' => $id,
                        'joined_on' => $joinedOn,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all(),
                );
            }

            $this->audit->record(
                $actor,
                AuditAction::UPDATE,
                $group,
                new: ['added_employee_ids' => $toAdd->all(), 'removed_employee_ids' => $toRemove->all()],
                reason: 'Perubahan anggota kelompok.',
            );

            return $group;
        });
    }
}
