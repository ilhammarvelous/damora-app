<?php

namespace App\Http\Controllers;

use App\Actions\LeaveTypes\CreateLeaveType;
use App\Actions\LeaveTypes\SetLeaveTypeActive;
use App\Actions\LeaveTypes\UpdateLeaveType;
use App\Enums\LeaveCategory;
use App\Http\Requests\StoreLeaveTypeRequest;
use App\Http\Requests\UpdateLeaveTypeRequest;
use App\Http\Requests\UpdateLeaveTypeStatusRequest;
use App\Http\Resources\LeaveTypeResource;
use App\Models\LeaveType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;


class LeaveTypeController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', LeaveType::class);

        // Jumlah jenis izin per perusahaan kecil, jadi daftar dikirim utuh tanpa paginasi
        $types = LeaveType::query()
            ->withCount('leaveRequests')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return Inertia::render('leave-types/index', [
            'leaveTypes' => LeaveTypeResource::collection($types)->resolve(),
            'categories' => collect(LeaveCategory::cases())
                ->map(fn (LeaveCategory $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
        ]);
    }

    public function store(StoreLeaveTypeRequest $request, CreateLeaveType $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Jenis izin berhasil ditambahkan.');
    }

    public function update(UpdateLeaveTypeRequest $request, LeaveType $leaveType, UpdateLeaveType $action): RedirectResponse
    {
        $action->execute($request->user(), $leaveType, $request->validated());

        return back()->with('success', 'Jenis izin berhasil diperbarui.');
    }

    public function updateStatus(UpdateLeaveTypeStatusRequest $request, LeaveType $leaveType, SetLeaveTypeActive $action): RedirectResponse
    {
        $active = $request->boolean('is_active');
        $action->execute($request->user(), $leaveType, $active);

        return back()->with('success', $active ? 'Jenis izin diaktifkan.' : 'Jenis izin dinonaktifkan.');
    }
}
