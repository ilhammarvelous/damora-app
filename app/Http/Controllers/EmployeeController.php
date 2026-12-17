<?php

namespace App\Http\Controllers;

use App\Actions\Employees\CreateEmployee;
use App\Actions\Employees\DeleteEmployee;
use App\Actions\Employees\ResetEmployeePassword;
use App\Actions\Employees\SetEmployeeActive;
use App\Actions\Employees\UpdateEmployee;
use App\Enums\BloodType;
use App\Enums\EducationLevel;
use App\Enums\EmergencyRelationship;
use App\Enums\EmployeeCategory;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\Religion;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Http\Requests\UpdateEmployeeStatusRequest;
use App\Http\Resources\EmployeeDetailResource;
use App\Http\Resources\EmployeeResource;
use App\Models\Department;
use App\Models\Division;
use App\Models\Employee;
use App\Models\EmploymentStatus;
use App\Models\Location;
use App\Models\Position;
use App\Models\WorkSchedule;
use App\Services\EmployeeCodeGenerator;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    private const TABS = ['aktif', 'nonaktif', 'baru', 'akan_berakhir'];

    public function index(Request $request, EmployeeCodeGenerator $codes): Response
    {
        Gate::authorize('viewAny', Employee::class);

        $company = $request->user()->company;
        $companyId = (int) $company->id;
        $today = CompanyTime::today($company->timezone);
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'aktif';
        $search = trim((string) $request->query('search', ''));

        $employees = Employee::listing() // tanpa data pribadi sensitif
            ->with(['position:id,name', 'department:id,name', 'division:id,name', 'employmentStatus:id,name'])
            ->withCount('locations')
            ->inTab($tab, $today)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q
                    ->where('full_name', 'ilike', $like)
                    ->orWhere('employee_code', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like)
                    ->orWhere('phone', 'ilike', $like));
            })
            ->orderBy('full_name')
            ->paginate(10)
            ->withQueryString();

        $date = CarbonImmutable::parse($today);

        // Satu query untuk keempat jumlah di tab
        $counts = DB::table('employees')->where('company_id', $companyId)->selectRaw(
            "count(*) filter (where status = 'aktif') as aktif,
             count(*) filter (where status <> 'aktif') as nonaktif,
             count(*) filter (where status = 'aktif' and start_date >= ?) as baru,
             count(*) filter (where status = 'aktif' and contract_end_date is not null and contract_end_date <= ?) as akan_berakhir",
            [$date->subDays(Employee::NEW_WITHIN_DAYS)->toDateString(), $date->addDays(Employee::ENDING_WITHIN_DAYS)->toDateString()],
        )->first();

        return Inertia::render('employees/index', [
            'employees' => EmployeeResource::collection($employees),
            'filters' => ['search' => $search, 'tab' => $tab],
            'counts' => [
                'aktif' => (int) $counts->aktif,
                'nonaktif' => (int) $counts->nonaktif,
                'baru' => (int) $counts->baru,
                'akan_berakhir' => (int) $counts->akan_berakhir,
            ],
            'options' => [
                'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
                'divisions' => Division::query()->orderBy('name')->get(['id', 'name']),
                'positions' => Position::query()->orderBy('name')->get(['id', 'name']),
                'employment_statuses' => EmploymentStatus::query()->orderBy('name')->get(['id', 'name', 'has_end_date']),
                'locations' => Location::query()->orderBy('name')->get(['id', 'name', 'gps_mode', 'is_active']),
                'work_schedules' => WorkSchedule::query()->orderBy('name')->get(['id', 'name', 'type', 'is_active']),
                'categories' => $this->options(EmployeeCategory::class),
                'genders' => $this->options(Gender::class),
                'religions' => $this->options(Religion::class),
                'blood_types' => $this->options(BloodType::class),
                'marital_statuses' => $this->options(MaritalStatus::class),
                'educations' => $this->options(EducationLevel::class),
                'emergency_relationships' => $this->options(EmergencyRelationship::class),
                'banks' => config('banks'),
            ],
            'defaults' => ['next_code' => $codes->peek($companyId), 'today' => $today],
        ]);
    }

    // Data lengkap satu karyawan untuk formulir ubah (hanya owner perusahaan itu)
    public function show(Request $request, Employee $employee): JsonResponse
    {
        Gate::authorize('view', $employee);

        return response()->json((new EmployeeDetailResource($employee))->resolve($request));
    }

    public function store(StoreEmployeeRequest $request, CreateEmployee $action): RedirectResponse
    {
        $result = $action->execute($request->user(), Arr::except($request->validated(), ['photo']), $request->file('photo'));

        $redirect = back()->with('success', 'Karyawan berhasil ditambahkan.');

        // Kata sandi hanya tampil bila dibuat sistem; yang diketik owner sudah diketahui owner
        return $result['temporary_password'] === null
            ? $redirect
            : $redirect->with('credentials', [
                'name' => $result['employee']->full_name,
                'email' => $result['employee']->email,
                'password' => $result['temporary_password'],
            ]);
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee, UpdateEmployee $action): RedirectResponse
    {
        $action->execute(
            $request->user(),
            $employee,
            Arr::except($request->validated(), ['photo', 'remove_photo']),
            $request->file('photo'),
            $request->boolean('remove_photo'),
        );

        return back()->with('success', 'Data karyawan berhasil diperbarui.');
    }

    public function updateStatus(UpdateEmployeeStatusRequest $request, Employee $employee, SetEmployeeActive $action): RedirectResponse
    {
        $active = $request->boolean('is_active');
        $action->execute($request->user(), $employee, $active);

        return back()->with('success', $active ? 'Karyawan diaktifkan.' : 'Karyawan dinonaktifkan.');
    }

    public function destroy(Request $request, Employee $employee, DeleteEmployee $action): RedirectResponse
    {
        Gate::authorize('delete', $employee);

        $action->execute($request->user(), $employee);

        return back()->with('success', 'Karyawan berhasil dihapus.');
    }

    public function resetPassword(Request $request, Employee $employee, ResetEmployeePassword $action): RedirectResponse
    {
        Gate::authorize('update', $employee);

        $password = $action->execute($request->user(), $employee);

        return back()
            ->with('success', 'Kata sandi sementara berhasil dibuat.')
            ->with('credentials', ['name' => $employee->full_name, 'email' => $employee->email, 'password' => $password]);
    }

    /**
     * @param  class-string<\BackedEnum>  $enum
     * @return list<array{value: string, label: string}>
     */
    private function options(string $enum): array
    {
        return collect($enum::cases())->map(fn ($case) => ['value' => $case->value, 'label' => $case->label()])->values()->all();
    }
}
