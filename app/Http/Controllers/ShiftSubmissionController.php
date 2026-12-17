<?php

namespace App\Http\Controllers;

use App\Actions\ShiftSubmissions\CreateShiftSubmission;
use App\Actions\ShiftSubmissions\DecideShiftSubmission;
// use App\Enums\AccountStatus;
use App\Http\Controllers\Concerns\ResolvesBoardContext;
use App\Http\Requests\DecideShiftSubmissionRequest;
use App\Http\Requests\StoreShiftSubmissionRequest;
use App\Http\Resources\ShiftSubmissionResource;
use App\Models\Employee;
use App\Models\Location;
use App\Models\ShiftSubmission;
use App\Models\WorkSchedule;
use App\Services\Schedule\ShiftEntryGuard;
use App\Support\CompanyTime;
use App\Support\WeekRange;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShiftSubmissionController extends Controller
{
    use ResolvesBoardContext;

    private const TABS = ['menunggu', 'disetujui', 'ditolak'];
    private const EMPLOYEE_LIMIT = 300;

    // Persetujuan Jadwal Kerja: daftar pengajuan
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ShiftSubmission::class);

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'semua';
        $search = trim((string) $request->query('search', ''));

        $counts = ShiftSubmission::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $submissions = ShiftSubmission::query()
            ->with(['location:id,name', 'submitter:id,email', 'decider:id,email'])
            ->when($tab !== 'semua', fn ($query) => $query->where('status', $tab))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->whereHas('location', fn ($q) => $q->where('name', 'ilike', $like));
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('shift-submissions/index', [
            'submissions' => ShiftSubmissionResource::collection($submissions),
            'filters' => ['search' => $search, 'tab' => $tab],
            'counts' => [
                'semua' => (int) $counts->sum(),
                'menunggu' => (int) ($counts['menunggu'] ?? 0),
                'disetujui' => (int) ($counts['disetujui'] ?? 0),
                'ditolak' => (int) ($counts['ditolak'] ?? 0),
            ],
        ]);
    }

    // Rincian satu pengajuan (JSON) untuk ditinjau sebelum diputuskan
    public function show(Request $request, ShiftSubmission $shiftSubmission): JsonResponse
    {
        Gate::authorize('view', $shiftSubmission);

        $shiftSubmission->load(['location:id,name', 'submitter:id,email', 'decider:id,email']);

        $entries = DB::table('shift_submission_entries as e')
            ->join('employees as emp', 'emp.id', '=', 'e.employee_id')
            ->leftJoin('work_schedules as w', 'w.id', '=', 'e.work_schedule_id')
            ->where('e.shift_submission_id', $shiftSubmission->id)
            ->orderBy('emp.full_name')
            ->orderBy('e.work_date')
            ->get(['e.employee_id', 'e.work_date', 'e.work_schedule_id', 'emp.full_name', 'emp.employee_code', 'w.name as schedule_name']);

        $rows = $entries->groupBy('employee_id')->map(fn ($group) => [
            'employee_id' => (int) $group->first()->employee_id,
            'full_name' => $group->first()->full_name,
            'employee_code' => $group->first()->employee_code,
            // tanggal => jam kerja; schedule_name kosong berarti Libur; tanggal yang tidak ada berarti tidak diubah
            'cells' => $group->mapWithKeys(fn ($e) => [substr((string) $e->work_date, 0, 10) => [
                'schedule_id' => $e->work_schedule_id === null ? null : (int) $e->work_schedule_id,
                'schedule_name' => $e->schedule_name,
            ]])->all(),
        ])->values();

        $overwrites = DB::table('shift_submission_entries as e')
            ->join('employee_shifts as s', fn ($join) => $join->on('s.employee_id', '=', 'e.employee_id')->on('s.work_date', '=', 'e.work_date'))
            ->where('e.shift_submission_id', $shiftSubmission->id)
            ->count();

        $days = collect(CarbonPeriod::create($shiftSubmission->start_date, $shiftSubmission->end_date))
            ->map(fn ($day) => ['date' => $day->toDateString(), 'day' => (int) $day->format('j'), 'weekday' => $day->isoWeekday()])
            ->values();

        return response()->json([
            'submission' => (new ShiftSubmissionResource($shiftSubmission))->resolve($request),
            'days' => $days,
            'rows' => $rows,
            'overwrites' => $overwrites, // jumlah sel yang akan menimpa jadwal yang sudah berlaku
        ]);
    }

    // Buat Jadwal Kerja: papan pengajuan shift per kantor
    public function create(Request $request, ShiftEntryGuard $guard): Response
    {
        Gate::authorize('create', ShiftSubmission::class);

        $company = $request->user()->company;
        $companyId = (int) $company->id;
        $today = CompanyTime::today($company->timezone);
        $monday = WeekRange::monday($request->query('week'), $today);
        $search = trim((string) $request->query('search', ''));

        $locations = Location::query()->orderBy('name')->get(['id', 'name', 'gps_mode', 'is_active']);
        $location = $this->pickLocation($request, $locations);

        $props = [
            'locations' => $this->locationOptions($locations),
            'location' => $location === null ? null : ['id' => $location->id, 'name' => $location->name],
            'week' => $this->weekProps($monday, $today),
            'filters' => ['search' => $search],
            'limits' => ['max_days' => CreateShiftSubmission::MAX_DAYS, 'max_entries' => StoreShiftSubmissionRequest::MAX_ENTRIES],
            'today' => $today,
        ];

        $empty = $props + ['employees' => [], 'shifts' => [], 'current' => [], 'previous' => [], 'locked' => [], 'pending' => []];

        if ($location === null) {
            return Inertia::render('shift-submissions/create', $empty);
        }

        // Karyawan di kantor ini yang memakai jam kerja bertipe Shift
        $employees = Employee::listing()
            ->active()
            ->with(['position:id,name', 'workSchedule:id,name'])
            ->whereIn('employees.id', DB::table('location_employees')->where('location_id', $location->id)->select('employee_id'))
            ->whereIn('employees.work_schedule_id', DB::table('work_schedules')->where('company_id', $companyId)->where('type', 'shift')->select('id'))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like));
            })
            ->orderBy('full_name')
            ->limit(self::EMPLOYEE_LIMIT)
            ->get();

        $ids = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $weekDates = collect($props['week']['days'])->pluck('date')->all();
        $previousFrom = $monday->subWeek()->toDateString();

        // Jadwal yang sudah berlaku pada minggu ini dan minggu sebelumnya (work_schedule_id kosong = libur)
        $entries = fn (string $from, string $to) => DB::table('employee_shifts')
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$from, $to])
            ->get(['employee_id', 'work_date', 'work_schedule_id'])
            ->map(fn ($row) => [
                'employee_id' => (int) $row->employee_id,
                'work_date' => substr((string) $row->work_date, 0, 10),
                'work_schedule_id' => $row->work_schedule_id === null ? null : (int) $row->work_schedule_id,
            ])->values()->all();

        $shifts = WorkSchedule::query()->where('type', 'shift')->active()->with('days')->orderBy('name')->get()->map(function (WorkSchedule $schedule) {
            $day = $schedule->days->first();

            return [
                'id' => $schedule->id,
                'name' => $schedule->name,
                'start_time' => $day?->hm('start_time'),
                'end_time' => $day?->hm('end_time'),
                'crosses_midnight' => (bool) $day?->crosses_midnight,
            ];
        })->values();

        return Inertia::render('shift-submissions/create', $props + [
            'employees' => $employees->map(fn (Employee $e) => [
                'id' => $e->id,
                'employee_code' => $e->employee_code,
                'full_name' => $e->full_name,
                'position_name' => $e->position?->name,
                'schedule_name' => $e->workSchedule?->name,
            ])->values(),
            'shifts' => $shifts,
            'current' => $entries($monday->toDateString(), $monday->addDays(6)->toDateString()),
            'previous' => $entries($previousFrom, $monday->subDay()->toDateString()),
            // Sel yang tidak bisa diubah: sudah ada absensi, atau masih menunggu keputusan di pengajuan lain
            'locked' => $guard->lockedKeys($companyId, $ids, $weekDates),
            'pending' => $guard->pendingKeys($companyId, $ids, $weekDates),
        ]);
    }

    public function store(StoreShiftSubmissionRequest $request, CreateShiftSubmission $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return redirect()->route('shift-submissions.index')->with('success', 'Pengajuan jadwal shift berhasil dikirim dan menunggu persetujuan.');
    }

    public function approve(DecideShiftSubmissionRequest $request, ShiftSubmission $shiftSubmission, DecideShiftSubmission $action): RedirectResponse
    {
        $action->approve($request->user(), $shiftSubmission, $request->validated('decision_note'));

        return back()->with('success', 'Pengajuan jadwal shift disetujui dan jadwal mulai berlaku.');
    }

    public function reject(DecideShiftSubmissionRequest $request, ShiftSubmission $shiftSubmission, DecideShiftSubmission $action): RedirectResponse
    {
        $action->reject($request->user(), $shiftSubmission, (string) $request->validated('decision_note'));

        return back()->with('success', 'Pengajuan jadwal shift ditolak.');
    }
}
