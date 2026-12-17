<?php

namespace App\Http\Controllers;


use App\Actions\PayRates\DeletePayRate;
use App\Actions\PayRates\SavePayRates;
use App\Enums\AccountStatus;
use App\Enums\EmployeeCategory;
use App\Enums\PayMethod;
use App\Http\Requests\StorePayRateRequest;
use App\Http\Resources\PayRateRowResource;
use App\Models\Employee;
use App\Models\EmployeePayRate;
use App\Services\Payroll\PayrollLock;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PayRateController extends Controller
{
    public function index(Request $request, PayrollLock $lock): Response
    {
        Gate::authorize('viewAny', EmployeePayRate::class);

        $company = $request->user()->company;
        $today = CompanyTime::today($company->timezone);
        $lastFinal = $lock->lastFinalEnd((int) $company->id);

        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $category = $request->query('category');
        $rate = $request->query('rate');

        $employees = Employee::listing() // tanpa kolom data wajah
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like));
            })
            ->when(in_array($status, array_column(AccountStatus::cases(), 'value'), true), fn ($query) => $query->where('status', $status))
            ->when(in_array($category, array_column(EmployeeCategory::cases(), 'value'), true), fn ($query) => $query->where('category', $category))
            ->when($rate === 'belum', fn ($query) => $query->whereDoesntHave('payRates', fn ($r) => $r->effectiveOn($today)))
            ->orderBy('full_name')
            ->paginate(15)
            ->withQueryString();

        $rates = EmployeePayRate::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->orderByDesc('effective_from')
            ->get()
            ->groupBy('employee_id');

        $employees->getCollection()->each(function (Employee $employee) use ($rates, $today, $lastFinal) {
            $list = $rates->get($employee->id, collect())->values();

            // Hanya tarif terakhir yang bisa dihapus, dan hanya bila belum tersentuh periode final
            $list->each(fn (EmployeePayRate $item, int $index) => $item->setAttribute(
                'can_delete',
                $index === 0 && ($lastFinal === null || $item->effective_from->toDateString() > $lastFinal),
            ));

            $employee->setAttribute('pay_rates', $list);
            $employee->setAttribute('current_rate', $list->first(fn (EmployeePayRate $item) => $item->effective_from->toDateString() <= $today
                && ($item->effective_until === null || $item->effective_until->toDateString() >= $today)));
            $employee->setAttribute('upcoming_rate', $list->filter(fn (EmployeePayRate $item) => $item->effective_from->toDateString() > $today)->last());
        });

        $missing = Employee::query()
            ->where('status', AccountStatus::ACTIVE->value)
            ->whereDoesntHave('payRates', fn ($r) => $r->effectiveOn($today))
            ->count();

        return Inertia::render('pay-rates/index', [
            'employees' => PayRateRowResource::collection($employees),
            'filters' => $request->only(['search', 'status', 'category', 'rate']),
            'missingCount' => $missing,
            'methods' => collect(PayMethod::cases())
                ->map(fn (PayMethod $case) => ['value' => $case->value, 'label' => $case->label(), 'unit' => $case->unitLabel()])
                ->values(),
            'categories' => collect(EmployeeCategory::cases())
                ->map(fn (EmployeeCategory $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
            'defaults' => [
                'today' => $today,
                'last_final_end' => $lastFinal,
                'max_employees' => StorePayRateRequest::MAX_EMPLOYEES,
                'max_base_rate' => StorePayRateRequest::MAX_BASE_RATE,
                'max_overtime_rate' => StorePayRateRequest::MAX_OVERTIME_RATE,
            ],
        ]);
    }

    public function store(StorePayRateRequest $request, SavePayRates $action): RedirectResponse
    {
        $result = $action->execute($request->user(), $request->validated());

        if ($result['created'] === 0) {
            return back()->with('success', 'Tidak ada perubahan: tarif karyawan terpilih sudah sama.');
        }

        $message = "Tarif gaji disimpan untuk {$result['created']} karyawan.";

        if ($result['unchanged'] > 0) {
            $message .= " {$result['unchanged']} karyawan dilewati karena tarifnya tidak berubah.";
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, EmployeePayRate $payRate, DeletePayRate $action): RedirectResponse
    {
        Gate::authorize('delete', $payRate);

        $action->execute($request->user(), $payRate);

        return back()->with('success', 'Tarif gaji dihapus.');
    }
}
