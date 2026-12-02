<?php

namespace App\Services\Assignments;

use App\Enums\AccountStatus;
use App\Enums\AssignmentEmployeeStatus;
use App\Enums\EmployeeCategory;
use App\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignmentStaffing
{
    /**
     * Karyawan yang boleh ditugaskan: milik perusahaan ini, aktif, dan berkategori sales lapangan.
     * ID milik perusahaan lain dianggap tidak ditemukan.
     *
     * @param  list<int|string>  $employeeIds
     * @return Collection<int, Employee> dikunci menurut id karyawan
     *
     * @throws ValidationException
     */
    public function eligible(int $companyId, array $employeeIds): Collection
    {
        $ids = collect($employeeIds)->map(fn ($id) => (int) $id)->unique()->values();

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
                'employee_ids' => 'Karyawan nonaktif tidak bisa ditugaskan: '.$inactive->pluck('full_name')->implode(', ').'.',
            ]);
        }

        $notSales = $employees->filter(fn (Employee $e) => $e->category !== EmployeeCategory::FIELD_SALES);
        if ($notSales->isNotEmpty()) {
            throw ValidationException::withMessages([
                'employee_ids' => 'Hanya sales lapangan yang bisa ditugaskan: '.$notSales->pluck('full_name')->implode(', ').'.',
            ]);
        }

        return $employees;
    }

    /**
     * Sales yang sudah absen di penugasan ini: status tiba atau selesai, atau sudah punya log absensi.
     *
     * @return list<int>
     */
    public function attendedEmployeeIds(int $assignmentId): array
    {
        $fromStatus = DB::table('assignment_employees')
            ->where('assignment_id', $assignmentId)
            ->whereIn('status', [AssignmentEmployeeStatus::ARRIVED->value, AssignmentEmployeeStatus::COMPLETED->value])
            ->pluck('employee_id');

        $fromLogs = DB::table('attendance_logs')
            ->where('assignment_id', $assignmentId)
            ->distinct()
            ->pluck('employee_id');

        return $fromStatus->merge($fromLogs)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function hasAttendance(int $assignmentId): bool
    {
        return $this->attendedEmployeeIds($assignmentId) !== [];
    }

    /**
     * Penugasan lain milik sales yang sama dan bertabrakan waktu (selain yang dibatalkan atau selesai).
     * Hanya peringatan; penugasan tetap boleh dibuat.
     *
     * @param  list<int>  $employeeIds
     * @return list<array{employee_id: int, full_name: string, employee_code: string, assignment_id: int, title: string}>
     */
    public function conflicts(int $companyId, array $employeeIds, CarbonInterface $start, CarbonInterface $end, ?int $exceptAssignmentId = null): array
    {
        if ($employeeIds === []) {
            return [];
        }

        return DB::table('assignment_employees as ae')
            ->join('assignments as a', 'a.id', '=', 'ae.assignment_id')
            ->join('employees as e', 'e.id', '=', 'ae.employee_id')
            ->where('a.company_id', $companyId)
            ->whereIn('ae.employee_id', $employeeIds)
            ->whereNotIn('a.status', ['dibatalkan', 'selesai'])
            ->where('a.start_at', '<', $end->toImmutable()->utc())
            ->where('a.end_at', '>', $start->toImmutable()->utc())
            ->when($exceptAssignmentId, fn ($query) => $query->where('a.id', '!=', $exceptAssignmentId))
            ->orderBy('e.full_name')
            ->get(['ae.employee_id', 'e.full_name', 'e.employee_code', 'a.id as assignment_id', 'a.title'])
            ->map(fn ($row) => [
                'employee_id' => (int) $row->employee_id,
                'full_name' => $row->full_name,
                'employee_code' => $row->employee_code,
                'assignment_id' => (int) $row->assignment_id,
                'title' => $row->title,
            ])
            ->all();
    }
}
