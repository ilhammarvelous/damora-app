<?php

namespace App\Actions\WorkSchedules;

use App\Enums\AccountStatus;
use App\Enums\AuditAction;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AddWorkScheduleEmployees
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Menerapkan jam kerja ke karyawan. Yang sudah memakai jam kerja ini dilewati;
     * yang memakai jam kerja lain ditolak (keluarkan dulu dari jam kerja lama).
     *
     * @param  list<int|string>  $employeeIds
     * @return int jumlah karyawan yang benar-benar ditambahkan
     *
     * @throws ValidationException
     */
    public function execute(User $actor, WorkSchedule $schedule, array $employeeIds): int
    {
        $ids = collect($employeeIds)->map(fn ($id) => (int) $id)->unique()->values();

        // Hanya karyawan perusahaan ini yang ditemukan; ID milik perusahaan lain dianggap tidak ada
        $employees = Employee::listing()
            ->where('employees.company_id', (int) $actor->company_id)
            ->whereIn('employees.id', $ids)
            ->get()
            ->keyBy('id');

        if ($employees->count() !== $ids->count()) {
            throw ValidationException::withMessages(['employee_ids' => 'Ada karyawan yang tidak ditemukan.']);
        }

        $inactive = $employees->filter(fn (Employee $e) => $e->status !== AccountStatus::ACTIVE);
        if ($inactive->isNotEmpty()) {
            throw ValidationException::withMessages([
                'employee_ids' => 'Karyawan nonaktif tidak bisa diberi jam kerja: '.$inactive->pluck('full_name')->take(3)->implode(', ').'.',
            ]);
        }

        if (! $schedule->is_active) {
            throw ValidationException::withMessages(['employee_ids' => 'Jam kerja nonaktif tidak bisa diterapkan.']);
        }

        return DB::transaction(function () use ($actor, $schedule, $ids, $employees) {
            DB::table('work_schedules')->where('id', $schedule->id)->lockForUpdate()->first();

            $current = DB::table('employees')->whereIn('id', $ids->all())->orderBy('id')->lockForUpdate()->pluck('work_schedule_id', 'id');

            $elsewhere = $ids->filter(fn (int $id) => $current->get($id) !== null && (int) $current->get($id) !== (int) $schedule->id);
            if ($elsewhere->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'employee_ids' => 'Sudah memakai jam kerja lain: '.$elsewhere->map(fn (int $id) => $employees[$id]->full_name)->take(3)->implode(', ').'. Keluarkan dari jam kerja lama terlebih dahulu.',
                ]);
            }

            $toAdd = $ids->filter(fn (int $id) => $current->get($id) === null)->values();

            if ($toAdd->isEmpty()) {
                return 0;
            }

            $updated = DB::table('employees')->whereIn('id', $toAdd->all())->whereNull('work_schedule_id')
                ->update(['work_schedule_id' => $schedule->id, 'updated_at' => now()]);

            $this->audit->record($actor, AuditAction::UPDATE, $schedule, new: ['added_employee_ids' => $toAdd->all()], reason: 'Penerapan jam kerja ke karyawan.');

            return $updated;
        });
    }
}
