<?php

namespace App\Http\Controllers;

use App\Actions\ShiftRosters\SaveShiftRoster;
use App\Enums\AccountStatus;
use App\Enums\EmployeeCategory;
use App\Http\Requests\SaveShiftRosterRequest;
use App\Http\Resources\RosterRowResource;
use App\Http\Resources\WorkScheduleOptionResource;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ShiftRoster;
use App\Models\WorkSchedule;
use App\Services\Schedule\AttendanceLock;
use App\Services\Schedule\ShiftResolver;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShiftRosterController extends Controller
{
    public function index(Request $request, ShiftResolver $resolver, AttendanceLock $lock): Response
    {
        Gate::authorize('viewAny', ShiftRoster::class);

        $timezone = $request->user()->company->timezone;
        $month = $this->parseMonth($request->query('month'), $timezone);
        $from = $month->toDateString();
        $to = $month->copy()->endOfMonth()->toDateString();

        $holidays = Holiday::query()
            ->whereBetween('holiday_date', [$from, $to])
            ->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => $holiday->name]);

        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $date = $day->format('Y-m-d');
            $days[] = [
                'date' => $date,
                'day' => (int) $day->format('j'),
                'weekday' => $day->isoWeekday(), // Senin = 1 sampai Minggu = 7
                'holiday' => $holidays->get($date),
            ];
        }
        $dates = array_column($days, 'date');

        $search = trim((string) $request->query('search', ''));
        $category = $request->query('category');

        $employees = Employee::listing()
            ->where('status', AccountStatus::ACTIVE->value)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('full_name', 'ilike', $like)->orWhere('employee_code', 'ilike', $like));
            })
            ->when(in_array($category, array_column(EmployeeCategory::cases(), 'value'), true), fn ($query) => $query->where('category', $category))
            ->orderBy('full_name')
            ->paginate(20)
            ->withQueryString();

        $collection = $employees->getCollection();
        $resolved = $resolver->resolveRange($collection, $from, $to);
        $locked = $lock->lockedMap($collection->pluck('id')->map(fn ($id) => (int) $id)->all(), $from, $to);

        $collection->each(function (Employee $employee) use ($resolved, $locked, $dates) {
            $cells = [];

            foreach ($dates as $date) {
                $result = $resolved[$employee->id][$date];
                $isLocked = isset($locked[$employee->id.'|'.$date]);

                $cells[$date] = [
                    'status' => $result->status, // shift, day_off, none
                    'schedule_id' => $result->isWorking() ? $result->scheduleId() : null,
                    'source' => $result->source, // roster, individual, group, default
                    'reason' => $result->reason, // roster, holiday, non_work_day, not_employed, no_schedule
                    'locked' => $isLocked,
                    'editable' => ! $isLocked && $result->reason !== 'not_employed',
                ];
            }

            $employee->setAttribute('roster_cells', $cells);
        });

        $schedules = WorkSchedule::query()->active()->orderByDesc('is_default')->orderBy('name')->get();

        return Inertia::render('rosters/index', [
            'month' => $month->format('Y-m'),
            'days' => $days,
            'rows' => RosterRowResource::collection($employees),
            'schedules' => WorkScheduleOptionResource::collection($schedules)->resolve(),
            'filters' => ['search' => $search, 'category' => $category, 'month' => $month->format('Y-m')],
            'categories' => collect(EmployeeCategory::cases())
                ->map(fn (EmployeeCategory $case) => ['value' => $case->value, 'label' => $case->label()])
                ->values(),
        ]);
    }

    public function update(SaveShiftRosterRequest $request, SaveShiftRoster $action): RedirectResponse
    {
        $result = $action->execute($request->user(), $request->validated('entries'));

        $changes = $result['shift'] + $result['off'] + $result['cleared'];

        if ($changes === 0) {
            return back()->with('success', 'Tidak ada perubahan roster.');
        }

        return back()->with('success', sprintf(
            'Roster disimpan: %d shift, %d libur, %d dikembalikan ke jadwal otomatis.',
            $result['shift'],
            $result['off'],
            $result['cleared'],
        ));
    }

    // Bulan tidak valid atau di luar 2000 sampai 2099 diganti bulan ini (zona waktu perusahaan)
    private function parseMonth(mixed $value, string $timezone): Carbon
    {
        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $match) && (int) $match[1] >= 2000 && (int) $match[1] <= 2099) {
            return Carbon::parse($value.'-01', $timezone)->startOfDay();
        }

        return Carbon::now($timezone)->startOfMonth();
    }
}
