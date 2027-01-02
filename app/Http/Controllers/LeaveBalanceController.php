<?php

namespace App\Http\Controllers;

use App\Actions\LeaveTypes\UpdateEmployeeLeaveEntitlement;
use App\Http\Requests\UpdateLeaveEntitlementRequest;
use App\Http\Resources\ArrayResource;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\Leave\LeaveBalance;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeaveBalanceController extends Controller
{
    private const SORTS = ['name', 'entitlement', 'taken', 'remaining'];
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /**
     * Hak, pemakaian, dan sisa cuti per karyawan pada satu tahun kalender.
     * Query: year (bawaan tahun ini), search, sort (name|entitlement|taken|remaining), dir, per_page, page.
     */
    public function index(Request $request, LeaveBalance $balance): Response
    {
        Gate::authorize('viewAny', LeaveRequest::class);

        $company = $request->user()->company;
        $companyId = (int) $company->id;
        $currentYear = (int) substr(CompanyTime::today($company->timezone), 0, 4);
        $requestedYear = (int) $request->query('year');
        $year = $requestedYear >= 2000 && $requestedYear <= 2099 ? $requestedYear : $currentYear;

        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->query('per_page') : 10;

        $default = $balance->defaultEntitlement($companyId);
        $taken = $balance->takenByEmployee($companyId, $year);

        // Karyawan aktif, ditambah yang sudah nonaktif tetapi punya cuti pada tahun itu
        $employees = Employee::listing()
            ->where(fn ($query) => $query->where('employees.status', 'aktif')->orWhereIn('employees.id', $taken->keys()->all()))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('employees.full_name', 'ilike', $like)->orWhere('employees.employee_code', 'ilike', $like));
            })
            ->get();

        $overrides = $balance->overrides($employees->pluck('id')->map(fn ($id) => (int) $id)->all());

        $rows = $employees->map(function (Employee $employee) use ($default, $taken, $overrides) {
            $own = $overrides->get($employee->id);
            $entitlement = $own ?? $default;
            $used = (int) ($taken[$employee->id] ?? 0);

            return [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'is_active' => $employee->status->value === 'aktif',
                'entitlement' => $entitlement,
                'is_custom' => $own !== null,
                'taken' => $used,
                'remaining' => $entitlement - $used, // negatif bila cuti melebihi hak
            ];
        });

        $key = $sort === 'name' ? 'full_name' : $sort;
        $sorted = $rows->sortBy(
            fn (array $row) => $sort === 'name' ? mb_strtolower($row[$key]) : [$row[$key], mb_strtolower($row['full_name'])],
            SORT_REGULAR,
            $dir === 'desc',
        )->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator($sorted->forPage($page, $perPage)->values(), $sorted->count(), $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        return Inertia::render('leave-requests/balance', [
            'rows' => ArrayResource::collection($paginator),
            'filters' => ['year' => $year, 'search' => $search, 'sort' => $sort, 'dir' => $dir, 'per_page' => $perPage],
            'default_entitlement' => $default,
            'years' => range($currentYear - 3, min(2099, $currentYear + 1)),
        ]);
    }

    public function update(UpdateLeaveEntitlementRequest $request, Employee $employee, UpdateEmployeeLeaveEntitlement $action): RedirectResponse
    {
        $days = $request->validated('annual_leave_days');

        $action->execute($request->user(), $employee, $days === null ? null : (int) $days);

        return back()->with('success', $days === null
            ? "Hak cuti {$employee->full_name} kembali mengikuti bawaan perusahaan."
            : "Hak cuti {$employee->full_name} diatur menjadi {$days} hari per tahun.");
    }
}
