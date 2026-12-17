<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Http\Controllers\Concerns\ResolvesBoardContext;
use App\Http\Resources\ScheduleBoardRowResource;
use App\Models\Employee;
use App\Models\Location;
use App\Models\WorkSchedule;
use App\Services\Schedule\ResolvedShift;
use App\Services\Schedule\ScheduleCell;
use App\Services\Schedule\ShiftResolver;
use App\Support\CompanyTime;
use App\Support\WeekRange;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleBoardController extends Controller
{
    use ResolvesBoardContext;

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /**
     * Jadwal satu minggu (Senin sampai Minggu) karyawan di satu kantor, per tab Office atau Shift.
     * Query: location_id, tab (office|shift), week (tanggal mana pun di minggu itu, Y-m-d), search, per_page, page.
     */
    public function index(Request $request, ShiftResolver $resolver): Response
    {
        Gate::authorize('viewAny', WorkSchedule::class);

        $company = $request->user()->company;
        $companyId = (int) $company->id;
        $today = CompanyTime::today($company->timezone);
        $monday = WeekRange::monday($request->query('week'), $today);
        $tab = $request->query('tab') === 'shift' ? 'shift' : 'office';
        $search = trim((string) $request->query('search', ''));
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->query('per_page') : 25;

        $locations = Location::query()->orderBy('name')->get(['id', 'name', 'gps_mode', 'is_active']);
        $location = $this->pickLocation($request, $locations);

        $props = [
            'locations' => $this->locationOptions($locations),
            'location' => $location === null ? null : ['id' => $location->id, 'name' => $location->name],
            'tab' => $tab,
            'filters' => ['search' => $search, 'per_page' => $perPage],
            'week' => $this->weekProps($monday, $today),
            'unscheduledCount' => Employee::active()->whereNull('work_schedule_id')->count(),
        ];

        if ($location === null) {
            return Inertia::render('schedule-board/index', $props + [
                'counts' => ['office' => 0, 'shift' => 0, 'total' => 0],
                'employees' => ScheduleBoardRowResource::collection(new LengthAwarePaginator([], 0, $perPage, 1, ['path' => $request->url()])),
                'totals' => (object) [],
            ]);
        }

        $atLocation = DB::table('location_employees')->where('location_id', $location->id)->select('employee_id');

        $counts = DB::table('employees as e')
            ->join('work_schedules as w', 'w.id', '=', 'e.work_schedule_id')
            ->where('e.company_id', $companyId)
            ->where('e.status', AccountStatus::ACTIVE->value)
            ->whereIn('e.id', $atLocation)
            ->selectRaw("count(*) filter (where w.type = 'office') as office, count(*) filter (where w.type = 'shift') as shift")
            ->first();

        // Seluruh karyawan tab ini (bukan hanya satu halaman), agar baris total mencakup semuanya
        $all = Employee::listing()
            ->active()
            ->with(['position:id,name', 'workSchedule:id,name,type'])
            ->whereIn('employees.id', $atLocation)
            ->whereIn('employees.work_schedule_id', DB::table('work_schedules')->where('company_id', $companyId)->where('type', $tab)->select('id'))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like));
            })
            ->orderBy('full_name')
            ->get();

        $resolved = $resolver->resolveRange($all, $monday->toDateString(), $monday->addDays(6)->toDateString());

        $totals = [];
        foreach ($resolved as $byDate) {
            foreach ($byDate as $date => $result) {
                $totals[$date] ??= ['working' => 0, 'off' => 0];

                if ($result->isWorking()) {
                    $totals[$date]['working']++;
                } elseif ($result->status === ResolvedShift::DAY_OFF) {
                    $totals[$date]['off']++;
                }
            }
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $slice = $all->forPage($page, $perPage)->values();

        foreach ($slice as $employee) {
            $employee->setAttribute('board_cells', collect($resolved[$employee->id])
                ->map(fn (ResolvedShift $result, string $date) => ScheduleCell::from($result, $date))
                ->values()
                ->all());
        }

        $paginator = new LengthAwarePaginator($slice, $all->count(), $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        return Inertia::render('schedule-board/index', $props + [
            'counts' => [
                'office' => (int) $counts->office,
                'shift' => (int) $counts->shift,
                'total' => (int) $counts->office + (int) $counts->shift,
            ],
            'employees' => ScheduleBoardRowResource::collection($paginator),
            'totals' => $totals,
        ]);
    }
}
