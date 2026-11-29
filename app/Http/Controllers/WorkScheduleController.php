<?php

namespace App\Http\Controllers;

use App\Actions\WorkSchedules\CreateWorkSchedule;
use App\Actions\WorkSchedules\SetWorkScheduleActive;
use App\Actions\WorkSchedules\UpdateWorkSchedule;
use App\Http\Requests\StoreWorkScheduleRequest;
use App\Http\Requests\UpdateWorkScheduleRequest;
use App\Http\Requests\UpdateWorkScheduleStatusRequest;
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
        $status = $request->query('status');

        $schedules = WorkSchedule::query()
            ->with('days')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'ilike', $like)->orWhere('shift_code', 'ilike', $like));
            })
            ->when(in_array($status, ['aktif', 'nonaktif'], true), fn ($query) => $query->where('is_active', $status === 'aktif'))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('work-schedules/index', [
            'schedules' => WorkScheduleResource::collection($schedules),
            'filters' => $request->only(['search', 'status']),
            'hasDefault' => WorkSchedule::query()->where('is_default', true)->exists(),
        ]);
    }

    public function store(StoreWorkScheduleRequest $request, CreateWorkSchedule $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Shift kerja berhasil ditambahkan.');
    }

    public function update(UpdateWorkScheduleRequest $request, WorkSchedule $workSchedule, UpdateWorkSchedule $action): RedirectResponse
    {
        $action->execute($request->user(), $workSchedule, $request->validated());

        return back()->with('success', 'Shift kerja berhasil diperbarui.');
    }

    public function updateStatus(UpdateWorkScheduleStatusRequest $request, WorkSchedule $workSchedule, SetWorkScheduleActive $action): RedirectResponse
    {
        $active = $request->boolean('is_active');
        $action->execute($request->user(), $workSchedule, $active);

        return back()->with('success', $active ? 'Shift kerja diaktifkan.' : 'Shift kerja dinonaktifkan.');
    }
}
