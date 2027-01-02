<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesBoardContext;
use App\Http\Resources\ArrayResource;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Services\Attendance\AttendancePresenter;
use App\Services\Schedule\ShiftResolver;
use App\Support\CompanyTime;
use App\Support\WeekRange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceRecapController extends Controller
{
    use ResolvesBoardContext;

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /**
     * Rekap satu minggu (Senin sampai Minggu) karyawan berjadwal, Office dan Shift.
     * Query: week (tanggal mana pun di minggu itu), type (semua|office|shift), search, per_page, page.
     */
    public function index(Request $request, ShiftResolver $resolver): Response
    {
        Gate::authorize('viewAny', AttendanceDay::class);

        $company = $request->user()->company;
        $companyId = (int) $company->id;
        $timezone = $company->timezone;
        $today = CompanyTime::today($timezone);
        $monday = WeekRange::monday($request->query('week'), $today);
        $start = $monday->toDateString();
        $end = $monday->addDays(6)->toDateString();
        $type = in_array($request->query('type'), ['office', 'shift'], true) ? $request->query('type') : 'semua';
        $search = trim((string) $request->query('search', ''));
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->query('per_page') : 25;

        $inWeek = fn ($query) => $query->where('employees.start_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('employees.end_date')->orWhere('employees.end_date', '>=', $start));

        $employees = Employee::listing()
            ->with(['position:id,name', 'workSchedule:id,name,type'])
            ->whereNotNull('employees.work_schedule_id')
            ->when($type !== 'semua', fn ($query) => $query->whereIn('employees.work_schedule_id', DB::table('work_schedules')->where('company_id', $companyId)->where('type', $type)->select('id')))
            ->tap($inWeek)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('employees.full_name', 'ilike', $like)->orWhere('employees.employee_code', 'ilike', $like));
            })
            ->orderBy('employees.full_name')
            ->paginate($perPage)
            ->withQueryString();

        $counts = DB::table('employees')->join('work_schedules as w', 'w.id', '=', 'employees.work_schedule_id')
            ->where('employees.company_id', $companyId)
            ->tap($inWeek)
            ->selectRaw("count(*) filter (where w.type = 'office') as office, count(*) filter (where w.type = 'shift') as shift")
            ->first();

        $page = $employees->getCollection();
        $resolved = $resolver->resolveRange($page, $start, $end);
        $days = AttendanceDay::query()->whereIn('employee_id', $page->pluck('id')->all())->whereBetween('work_date', [$start, $end])
            ->with('leaveRequest:id,absence_label')->get()
            ->keyBy(fn ($d) => $d->employee_id.'|'.$d->work_date->toDateString());

        $employees->through(function (Employee $employee) use ($resolved, $days, $today, $timezone) {
            $cells = [];

            foreach ($resolved[$employee->id] as $date => $result) {
                $day = $days->get($employee->id.'|'.$date);
                $status = AttendancePresenter::status($day, $result, $date, $today);

                $cells[] = [
                    'date' => $date,
                    'key' => AttendancePresenter::recapKey($status, $day), // lengkap | tanpa_pulang | tidak_hadir | izin | belum | libur | null
                    'status_label' => $status === null ? null : ($status === 'izin' ? ($day?->leaveRequest?->absence_label ?? AttendancePresenter::LABELS[$status]) : AttendancePresenter::LABELS[$status]),
                    'in' => $day?->clock_in_at?->toImmutable()->setTimezone($timezone)->format('H:i'),
                    'out' => $day?->clock_out_at?->toImmutable()->setTimezone($timezone)->format('H:i'),
                ];
            }

            return [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'position_name' => $employee->position?->name,
                'schedule_name' => $employee->workSchedule?->name,
                'schedule_type' => $employee->workSchedule?->type->value,
                'photo_url' => $employee->photo_file_id === null ? null : route('employees.photo', $employee->id).'?v='.$employee->photo_file_id,
                'cells' => $cells,
            ];
        });

        return Inertia::render('attendance/recap', [
            'rows' => ArrayResource::collection($employees),
            'week' => $this->weekProps($monday, $today),
            'type' => $type,
            'counts' => ['office' => (int) $counts->office, 'shift' => (int) $counts->shift, 'semua' => (int) $counts->office + (int) $counts->shift],
            'filters' => ['search' => $search, 'per_page' => $perPage],
            'unscheduledCount' => Employee::active()->whereNull('work_schedule_id')->count(),
        ]);
    }
}
