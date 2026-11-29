<?php

namespace App\Http\Controllers;

use App\Actions\ScheduleAssignments\CreateScheduleAssignment;
use App\Actions\ScheduleAssignments\DeleteScheduleAssignment;
use App\Actions\ScheduleAssignments\EndScheduleAssignment;
use App\Enums\AccountStatus;
use App\Http\Requests\EndScheduleAssignmentRequest;
use App\Http\Requests\StoreScheduleAssignmentRequest;
use App\Http\Resources\EmployeeOptionResource;
use App\Http\Resources\ScheduleAssignmentResource;
use App\Http\Resources\WorkScheduleOptionResource;
use App\Models\Employee;
use App\Models\EmployeeGroup;
use App\Models\ScheduleAssignment;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleAssignmentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ScheduleAssignment::class);

        $today = Carbon::now($request->user()->company->timezone)->toDateString();
        $search = trim((string) $request->query('search', ''));
        $target = $request->query('target');
        $status = $request->query('status');

        $assignments = ScheduleAssignment::query()
            ->with([
                'schedule:id,name,shift_code,clock_in_time,clock_out_time,crosses_midnight',
                'employee' => fn ($query) => $query->listing(),
                'group:id,name',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($q) => $q
                    ->whereHas('employee', fn ($e) => $e->where(fn ($w) => $w->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like)))
                    ->orWhereHas('group', fn ($g) => $g->where('name', 'ilike', $like))
                    ->orWhereHas('schedule', fn ($s) => $s->where('name', 'ilike', $like)));
            })
            ->when($target === 'employee', fn ($query) => $query->whereNotNull('employee_id'))
            ->when($target === 'group', fn ($query) => $query->whereNotNull('group_id'))
            ->when($status === 'berlaku', fn ($query) => $query
                ->where('effective_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $today)))
            ->when($status === 'akan_datang', fn ($query) => $query->where('effective_from', '>', $today))
            ->when($status === 'berakhir', fn ($query) => $query->where('effective_until', '<', $today))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $assignments->getCollection()->each(fn (ScheduleAssignment $a) => $a->setAttribute('phase', $a->phaseOn($today)));

        $employees = Employee::listing()->where('status', AccountStatus::ACTIVE->value)->orderBy('full_name')->get();
        $groups = EmployeeGroup::query()->orderBy('name')->get(['id', 'name']);
        $schedules = WorkSchedule::query()->active()->orderByDesc('is_default')->orderBy('name')->get();

        return Inertia::render('schedule-assignments/index', [
            'assignments' => ScheduleAssignmentResource::collection($assignments),
            'filters' => $request->only(['search', 'target', 'status']),
            'employeeOptions' => EmployeeOptionResource::collection($employees)->resolve(),
            'groupOptions' => $groups->map(fn ($group) => ['id' => $group->id, 'name' => $group->name])->values(),
            'scheduleOptions' => WorkScheduleOptionResource::collection($schedules)->resolve(),
            'defaults' => ['today' => $today],
            'hasDefault' => WorkSchedule::query()->where('is_default', true)->exists(),
        ]);
    }

    public function store(StoreScheduleAssignmentRequest $request, CreateScheduleAssignment $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Penerapan shift berhasil ditambahkan.');
    }

    public function end(EndScheduleAssignmentRequest $request, ScheduleAssignment $scheduleAssignment, EndScheduleAssignment $action): RedirectResponse
    {
        $action->execute($request->user(), $scheduleAssignment, $request->validated('effective_until'));

        return back()->with('success', 'Penerapan shift berhasil diakhiri.');
    }

    public function destroy(Request $request, ScheduleAssignment $scheduleAssignment, DeleteScheduleAssignment $action): RedirectResponse
    {
        Gate::authorize('delete', $scheduleAssignment);

        $action->execute($request->user(), $scheduleAssignment);

        return back()->with('success', 'Penerapan shift berhasil dihapus.');
    }
}
