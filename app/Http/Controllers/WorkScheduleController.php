<?php

namespace App\Http\Controllers;

use App\Actions\WorkSchedules\CreateWorkSchedule;
use App\Actions\WorkSchedules\DeleteWorkSchedule;
use App\Actions\WorkSchedules\UpdateWorkSchedule;
use App\Http\Requests\WorkScheduleRequest;
use App\Http\Resources\WorkScheduleResource;
use App\Models\WorkSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', WorkSchedule::class);

        $search = trim((string) $request->query('search', ''));

        $schedules = WorkSchedule::query()
            ->selectRaw('work_schedules.*, (
                exists (select 1 from employee_shifts es where es.work_schedule_id = work_schedules.id)
                or exists (select 1 from shift_submission_entries se where se.work_schedule_id = work_schedules.id)
            ) as used_by_shifts')
            ->withCount('employees')
            ->with('days')
            ->when($search !== '', fn ($query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('work-schedules/index', [
            'workSchedules' => WorkScheduleResource::collection($schedules),
            'filters' => ['search' => $search],
            // Isian awal formulir tambah (sama dengan contoh referensi)
            'defaults' => [
                'check_in_open_minutes' => 30,
                'late_tolerance_minutes' => 5,
                'start_time' => '08:00',
                'end_time' => '16:00',
                'break_start_time' => '12:00',
                'break_end_time' => '13:00',
            ],
        ]);
    }

    public function store(WorkScheduleRequest $request, CreateWorkSchedule $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Jam kerja berhasil ditambahkan.');
    }

    public function update(WorkScheduleRequest $request, WorkSchedule $workSchedule, UpdateWorkSchedule $action): RedirectResponse
    {
        $action->execute($request->user(), $workSchedule, $request->validated());

        return back()->with('success', 'Jam kerja berhasil diperbarui.');
    }

    public function destroy(Request $request, WorkSchedule $workSchedule, DeleteWorkSchedule $action): RedirectResponse
    {
        Gate::authorize('delete', $workSchedule);

        $action->execute($request->user(), $workSchedule);

        return back()->with('success', 'Jam kerja berhasil dihapus.');
    }
}
