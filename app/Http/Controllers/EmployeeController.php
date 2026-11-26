<?php

namespace App\Http\Controllers;

use App\Actions\Employees\CreateEmployee;
use App\Actions\Employees\ReplaceEmployeeFace;
use App\Actions\Employees\ResetEmployeePassword;
use App\Actions\Employees\SetEmployeeActive;
use App\Actions\Employees\UpdateEmployee;
use App\Enums\AccountStatus;
use App\Enums\EmployeeCategory;
use App\Http\Requests\ReplaceEmployeeFaceRequest;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Http\Requests\UpdateEmployeeStatusRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Services\EmployeeCodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(Request $request, EmployeeCodeGenerator $codes): Response
    {
        Gate::authorize('viewAny', Employee::class);

        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $category = $request->query('category');

        $employees = Employee::listing() // tanpa kolom data wajah
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q
                    ->where('full_name', 'ilike', $like)
                    ->orWhere('employee_code', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like)
                    ->orWhere('phone', 'ilike', $like));
            })
            ->when(in_array($status, array_column(AccountStatus::cases(), 'value'), true), fn ($query) => $query->where('status', $status))
            ->when(in_array($category, array_column(EmployeeCategory::cases(), 'value'), true), fn ($query) => $query->where('category', $category))
            ->orderBy('full_name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('employees/index', [
            'employees' => EmployeeResource::collection($employees),
            'filters' => $request->only(['search', 'status', 'category']),
            'categories' => collect(EmployeeCategory::cases())
                ->map(fn (EmployeeCategory $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
            'defaults' => ['next_code' => $codes->peek((int) $request->user()->company_id)],
        ]);
    }

    public function store(StoreEmployeeRequest $request, CreateEmployee $action): RedirectResponse
    {
        $result = $action->execute(
            $request->user(),
            Arr::except($request->validated(), ['face_photo']),
            $request->file('face_photo'),
        );

        return back()
            ->with('success', 'Karyawan berhasil ditambahkan.')
            ->with('credentials', [
                'name' => $result['employee']->full_name,
                'email' => $result['employee']->email,
                'password' => $result['temporary_password'],
            ]);
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee, UpdateEmployee $action): RedirectResponse
    {
        $action->execute($request->user(), $employee, $request->validated());

        return back()->with('success', 'Data karyawan berhasil diperbarui.');
    }

    public function updateStatus(UpdateEmployeeStatusRequest $request, Employee $employee, SetEmployeeActive $action): RedirectResponse
    {
        $active = $request->boolean('is_active');
        $action->execute($request->user(), $employee, $active);

        return back()->with('success', $active ? 'Karyawan diaktifkan.' : 'Karyawan dinonaktifkan.');
    }

    public function replaceFace(ReplaceEmployeeFaceRequest $request, Employee $employee, ReplaceEmployeeFace $action): RedirectResponse
    {
        $action->execute($request->user(), $employee, $request->file('face_photo'));

        return back()->with('success', 'Foto wajah berhasil diganti.');
    }

    public function resetPassword(Request $request, Employee $employee, ResetEmployeePassword $action): RedirectResponse
    {
        Gate::authorize('update', $employee);

        $password = $action->execute($request->user(), $employee);

        return back()
            ->with('success', 'Kata sandi sementara berhasil dibuat.')
            ->with('credentials', [
                'name' => $employee->full_name,
                'email' => $employee->email,
                'password' => $password,
            ]);
    }
}
