<?php

namespace App\Http\Controllers;

use App\Actions\Assignments\CancelAssignment;
use App\Actions\Assignments\CreateAssignment;
use App\Actions\Assignments\UpdateAssignment;
use App\Enums\AccountStatus;
use App\Enums\EmployeeCategory;
use App\Http\Requests\AssignmentRequest;
use App\Http\Requests\CancelAssignmentRequest;
use App\Http\Requests\StoreAssignmentRequest;
use App\Http\Requests\UpdateAssignmentRequest;
use App\Http\Resources\AssignmentResource;
use App\Http\Resources\EmployeeOptionResource;
use App\Models\Assignment;
use App\Models\Employee;
use App\Support\AssignmentConflicts;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AssignmentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Assignment::class);

        $company = $request->user()->company;
        $now = now();
        $search = trim((string) $request->query('search', ''));
        $phase = $request->query('status');

        $assignments = Assignment::query()
            ->with(['employees' => fn ($query) => $query->listing()->orderBy('full_name')]) // tanpa kolom data wajah
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($q) => $q
                    ->where('title', 'ilike', $like)
                    ->orWhere('address', 'ilike', $like)
                    ->orWhereHas('employees', fn ($e) => $e->where(fn ($w) => $w
                        ->where('full_name', 'ilike', $like)
                        ->orWhere('employee_code', 'ilike', $like))));
            })
            ->when(in_array($phase, Assignment::PHASES, true), fn ($query) => $query->inPhase($phase, $now))
            ->orderByDesc('start_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $sales = Employee::listing()
            ->where('status', AccountStatus::ACTIVE->value)
            ->where('category', EmployeeCategory::FIELD_SALES->value)
            ->orderBy('full_name')
            ->get();

        return Inertia::render('assignments/index', [
            'assignments' => AssignmentResource::collection($assignments),
            'filters' => $request->only(['search', 'status']),
            'salesOptions' => EmployeeOptionResource::collection($sales)->resolve(),
            'defaults' => [
                'radius_m' => $company->initial_geofence_radius_m,
                'now_local' => CompanyTime::format($now, $company->timezone),
                'min_radius_m' => AssignmentRequest::MIN_RADIUS_M,
                'max_radius_m' => AssignmentRequest::MAX_RADIUS_M,
                'max_span_days' => AssignmentRequest::MAX_SPAN_DAYS,
            ],
        ]);
    }

    public function store(StoreAssignmentRequest $request, CreateAssignment $action): RedirectResponse
    {
        $result = $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Penugasan berhasil ditambahkan.'.AssignmentConflicts::note($result['conflicts']));
    }

    public function update(UpdateAssignmentRequest $request, Assignment $assignment, UpdateAssignment $action): RedirectResponse
    {
        $result = $action->execute($request->user(), $assignment, $request->validated());

        return back()->with('success', 'Penugasan berhasil diperbarui.'.AssignmentConflicts::note($result['conflicts']));
    }

    public function cancel(CancelAssignmentRequest $request, Assignment $assignment, CancelAssignment $action): RedirectResponse
    {
        $action->execute($request->user(), $assignment, $request->validated('reason'));

        return back()->with('success', 'Penugasan berhasil dibatalkan.');
    }
}
