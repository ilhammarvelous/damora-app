<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArrayResource;
use App\Models\AttendanceDay;
use App\Models\Division;
use App\Models\Employee;
use App\Models\Location;
use App\Models\OvertimeRecord;
use App\Services\Attendance\AttendancePresenter;
use App\Support\CompanyTime;
use App\Support\PeriodInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceHistoryController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];
    private const MAX_EMPLOYEE_FILTER = 50;
    private const EMPLOYEE_OPTION_LIMIT = 500;

    /**
     * Riwayat kehadiran. Query: from, to (bawaan bulan berjalan), division_id, location_id,
     * employee_ids[], search, per_page, page. Hanya hari yang punya catatan masuk.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AttendanceDay::class);

        $timezone = $request->user()->company->timezone;
        $today = CarbonImmutable::parse(CompanyTime::today($timezone));
        [$from, $to] = PeriodInput::resolve($request, $today);

        $divisionId = $this->idOf($request->query('division_id'));
        $locationId = $this->idOf($request->query('location_id'));
        $employeeIds = collect((array) $request->query('employee_ids', []))
            ->filter(fn ($value) => is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0)
            ->map(fn ($value) => (int) $value)->unique()->take(self::MAX_EMPLOYEE_FILTER)->values()->all();
        $search = trim((string) $request->query('search', ''));
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->query('per_page') : 10;

        $days = AttendanceDay::query()
            ->whereNotNull('clock_in_at')
            ->whereBetween('work_date', [$from, $to])
            ->when($divisionId, fn ($query) => $query->whereIn('employee_id', DB::table('employees')->where('division_id', $divisionId)->select('id')))
            ->when($locationId, fn ($query) => $query->whereIn('id', DB::table('attendance_logs')->where('location_id', $locationId)->select('attendance_day_id')))
            ->when($employeeIds !== [], fn ($query) => $query->whereIn('employee_id', $employeeIds))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->whereIn('employee_id', DB::table('employees')->where(fn ($e) => $e->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like))->select('id'));
            })
            ->with(['employee:id,employee_code,full_name,position_id,photo_file_id', 'employee.position:id,name', 'checkIn.location:id,name', 'checkOut', 'schedule:id,name,type'])
            ->orderByDesc('work_date')->orderByDesc('clock_in_at')->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $page = $days->getCollection();
        $overtime = collect();

        if ($page->isNotEmpty()) {
            [$lower, $upper] = AttendancePresenter::bounds(
                $page->min(fn ($d) => $d->work_date->toDateString()),
                $page->max(fn ($d) => $d->work_date->toDateString()),
                $timezone,
            );

            $overtime = OvertimeRecord::query()->whereIn('employee_id', $page->pluck('employee_id')->unique()->all())->where('status', 'disetujui')
                ->where('starts_at', '>=', $lower)->where('starts_at', '<', $upper)->orderBy('starts_at')->get()
                ->groupBy(fn ($o) => $o->employee_id.'|'.$o->starts_at->toImmutable()->setTimezone($timezone)->toDateString());
        }

        $days->through(fn (AttendanceDay $day) => [
            'id' => $day->id,
            'date' => $day->work_date->toDateString(),
            'employee' => [
                'id' => $day->employee->id,
                'employee_code' => $day->employee->employee_code,
                'full_name' => $day->employee->full_name,
                'position_name' => $day->employee->position?->name,
                'photo_url' => $day->employee->photo_file_id === null ? null : route('employees.photo', $day->employee->id).'?v='.$day->employee->photo_file_id,
            ],
            'check_in' => AttendancePresenter::log($day->checkIn, $timezone),
            'check_out' => AttendancePresenter::log($day->checkOut, $timezone),
            'location_name' => $day->checkIn?->location?->name,
            'schedule' => $day->schedule === null ? null : ['name' => $day->schedule->name, 'type' => $day->schedule->type->value],
            'status' => $day->early_leave_minutes > 0 ? 'pulang_cepat' : 'hadir',
            'late_minutes' => $day->late_minutes,
            'early_leave_minutes' => $day->early_leave_minutes,
            'overtime' => $overtime->get($day->employee_id.'|'.$day->work_date->toDateString(), collect())->map(fn ($o) => AttendancePresenter::overtime($o, $timezone))->values(),
        ]);

        $options = Employee::listing()->active()->orderBy('full_name')->limit(self::EMPLOYEE_OPTION_LIMIT)->get();
        $placements = DB::table('location_employees')->whereIn('employee_id', $options->pluck('id')->all())->get(['employee_id', 'location_id'])->groupBy('employee_id');

        return Inertia::render('attendance/history', [
            'rows' => ArrayResource::collection($days),
            'filters' => [
                'from' => $from,
                'to' => $to,
                'division_id' => $divisionId === null ? '' : (string) $divisionId,
                'location_id' => $locationId === null ? '' : (string) $locationId,
                'employee_ids' => $employeeIds,
                'search' => $search,
                'per_page' => $perPage,
            ],
            'options' => [
                'divisions' => Division::query()->orderBy('name')->get(['id', 'name']),
                'locations' => Location::query()->orderBy('name')->get(['id', 'name', 'is_active']),
                'employees' => $options->map(fn (Employee $e) => [
                    'id' => $e->id,
                    'full_name' => $e->full_name,
                    'employee_code' => $e->employee_code,
                    'location_ids' => $placements->get($e->id, collect())->pluck('location_id')->map(fn ($id) => (int) $id)->values(),
                ])->values(),
            ],
            'today' => $today->toDateString(),
        ]);
    }

    private function idOf(mixed $value): ?int
    {
        return is_scalar($value) && ctype_digit((string) $value) && (int) $value > 0 ? (int) $value : null;
    }
}
