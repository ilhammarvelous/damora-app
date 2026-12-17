<?php

namespace App\Http\Controllers;

use App\Actions\Departments\CreateDepartment;
use App\Actions\Departments\DeleteDepartment;
use App\Actions\Departments\UpdateDepartment;
use App\Http\Requests\DepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Department::class);

        $search = trim((string) $request->query('search', ''));

        $departments = Department::query()
            ->withCount('employees')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where('name', 'ilike', $like);
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('departments/index', [
            'departments' => DepartmentResource::collection($departments),
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(DepartmentRequest $request, CreateDepartment $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Departemen berhasil ditambahkan.');
    }

    public function update(DepartmentRequest $request, Department $department, UpdateDepartment $action): RedirectResponse
    {
        $action->execute($request->user(), $department, $request->validated());

        return back()->with('success', 'Departemen berhasil diperbarui.');
    }

    public function destroy(Request $request, Department $department, DeleteDepartment $action): RedirectResponse
    {
        Gate::authorize('delete', $department);

        $action->execute($request->user(), $department);

        return back()->with('success', 'Departemen berhasil dihapus.');
    }
}
