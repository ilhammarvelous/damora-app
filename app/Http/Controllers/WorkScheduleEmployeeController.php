<?php

namespace App\Http\Controllers;

use App\Actions\WorkSchedules\AddWorkScheduleEmployees;
use App\Actions\WorkSchedules\RemoveWorkScheduleEmployee;
use App\Enums\AccountStatus;
use App\Http\Requests\StoreWorkScheduleEmployeesRequest;
use App\Http\Resources\EmployeeOptionResource;
use App\Models\Employee;
use App\Models\WorkSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class WorkScheduleEmployeeController extends Controller
{
    private const PER_PAGE = 10;
    private const CANDIDATE_LIMIT = 20;

    // Karyawan yang memakai jam kerja ini (JSON, berhalaman, bisa dicari)
    public function index(Request $request, WorkSchedule $workSchedule): AnonymousResourceCollection
    {
        Gate::authorize('view', $workSchedule);

        $members = Employee::listing() // tanpa data pribadi sensitif
            ->where('employees.work_schedule_id', $workSchedule->id)
            ->when($this->like($request->query('search')), fn ($query, $like) => $query
                ->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
            ->orderBy('full_name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return EmployeeOptionResource::collection($members);
    }

    // Calon: karyawan aktif yang belum punya jam kerja (maksimal 20 hasil)
    public function candidates(Request $request, WorkSchedule $workSchedule): JsonResponse
    {
        Gate::authorize('view', $workSchedule);

        $rows = Employee::listing()
            ->where('employees.status', AccountStatus::ACTIVE->value)
            ->whereNull('employees.work_schedule_id')
            ->when($this->like($request->query('q')), fn ($query, $like) => $query
                ->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
            ->orderBy('full_name')
            ->limit(self::CANDIDATE_LIMIT)
            ->get();

        return response()->json(['data' => EmployeeOptionResource::collection($rows)->resolve($request)]);
    }

    public function store(StoreWorkScheduleEmployeesRequest $request, WorkSchedule $workSchedule, AddWorkScheduleEmployees $action): RedirectResponse
    {
        $added = $action->execute($request->user(), $workSchedule, $request->validated('employee_ids'));

        return back()->with('success', $added === 0
            ? 'Karyawan terpilih sudah memakai jam kerja ini.'
            : "{$added} karyawan memakai jam kerja {$workSchedule->name}.");
    }

    public function destroy(Request $request, WorkSchedule $workSchedule, Employee $employee, RemoveWorkScheduleEmployee $action): RedirectResponse
    {
        Gate::authorize('update', $workSchedule);

        $action->execute($request->user(), $workSchedule, $employee);

        return back()->with('success', "{$employee->full_name} dikeluarkan dari jam kerja {$workSchedule->name}.");
    }

    private function like(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : '%'.addcslashes($text, '%_\\').'%';
    }
}
