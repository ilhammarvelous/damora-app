<?php

namespace App\Http\Controllers;

use App\Actions\EmployeeGroups\CreateEmployeeGroup;
use App\Actions\EmployeeGroups\DeleteEmployeeGroup;
use App\Actions\EmployeeGroups\SyncEmployeeGroupMembers;
use App\Actions\EmployeeGroups\UpdateEmployeeGroup;
use App\Http\Requests\StoreEmployeeGroupRequest;
use App\Http\Requests\UpdateEmployeeGroupMembersRequest;
use App\Http\Requests\UpdateEmployeeGroupRequest;
use App\Http\Resources\EmployeeGroupResource;
use App\Http\Resources\EmployeeOptionResource;
use App\Models\Employee;
use App\Models\EmployeeGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeGroupController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', EmployeeGroup::class);

        $search = trim((string) $request->query('search', ''));

        $groups = EmployeeGroup::query()
            ->withCount(['employees', 'scheduleAssignments'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where('name', 'ilike', $like);
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        // Daftar ID anggota tiap kelompok pada halaman ini, untuk dialog kelola anggota
        $members = DB::table('employee_group_members')
            ->whereIn('group_id', $groups->pluck('id'))
            ->orderBy('employee_id')
            ->get(['group_id', 'employee_id'])
            ->groupBy('group_id');

        $groups->getCollection()->each(function (EmployeeGroup $group) use ($members) {
            $group->setAttribute(
                'member_ids',
                ($members[$group->id] ?? collect())->pluck('employee_id')->map(fn ($id) => (int) $id)->values()->all(),
            );
        });

        $options = Employee::listing()->orderBy('full_name')->get();

        return Inertia::render('employee-groups/index', [
            'groups' => EmployeeGroupResource::collection($groups),
            'filters' => $request->only(['search']),
            'employeeOptions' => EmployeeOptionResource::collection($options)->resolve(),
        ]);
    }

    public function store(StoreEmployeeGroupRequest $request, CreateEmployeeGroup $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Kelompok karyawan berhasil ditambahkan.');
    }

    public function update(UpdateEmployeeGroupRequest $request, EmployeeGroup $employeeGroup, UpdateEmployeeGroup $action): RedirectResponse
    {
        $action->execute($request->user(), $employeeGroup, $request->validated());

        return back()->with('success', 'Kelompok karyawan berhasil diperbarui.');
    }

    public function updateMembers(UpdateEmployeeGroupMembersRequest $request, EmployeeGroup $employeeGroup, SyncEmployeeGroupMembers $action): RedirectResponse
    {
        $action->execute($request->user(), $employeeGroup, $request->validated('employee_ids'));

        return back()->with('success', 'Anggota kelompok berhasil diperbarui.');
    }

    public function destroy(Request $request, EmployeeGroup $employeeGroup, DeleteEmployeeGroup $action): RedirectResponse
    {
        Gate::authorize('delete', $employeeGroup);

        $action->execute($request->user(), $employeeGroup);

        return back()->with('success', 'Kelompok karyawan berhasil dihapus.');
    }
}
