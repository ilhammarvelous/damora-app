<?php

namespace App\Http\Controllers;

use App\Actions\EmploymentStatuses\CreateEmploymentStatus;
use App\Actions\EmploymentStatuses\DeleteEmploymentStatus;
use App\Actions\EmploymentStatuses\UpdateEmploymentStatus;
use App\Http\Requests\EmploymentStatusRequest;
use App\Http\Resources\EmploymentStatusResource;
use App\Models\EmploymentStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EmploymentStatusController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', EmploymentStatus::class);

        $search = trim((string) $request->query('search', ''));

        $statuses = EmploymentStatus::query()
            ->withCount('employees')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where('name', 'ilike', $like);
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('employment-statuses/index', [
            'employmentStatuses' => EmploymentStatusResource::collection($statuses),
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(EmploymentStatusRequest $request, CreateEmploymentStatus $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Status karyawan berhasil ditambahkan.');
    }

    public function update(EmploymentStatusRequest $request, EmploymentStatus $employmentStatus, UpdateEmploymentStatus $action): RedirectResponse
    {
        $action->execute($request->user(), $employmentStatus, $request->validated());

        return back()->with('success', 'Status karyawan berhasil diperbarui.');
    }

    public function destroy(Request $request, EmploymentStatus $employmentStatus, DeleteEmploymentStatus $action): RedirectResponse
    {
        Gate::authorize('delete', $employmentStatus);

        $action->execute($request->user(), $employmentStatus);

        return back()->with('success', 'Status karyawan berhasil dihapus.');
    }
}
