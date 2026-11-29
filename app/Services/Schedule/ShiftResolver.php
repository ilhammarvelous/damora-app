<?php

namespace App\Services\Schedule;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ScheduleAssignment;
use App\Models\Scopes\CompanyScope;
use App\Models\ShiftRoster;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class ShiftResolver
{
    private const MAX_DAYS = 400;

    public function resolve(Employee $employee, string $date): ResolvedShift
    {
        return $this->resolveRange(collect([$employee]), $date, $date)[$employee->id][$date];
    }

    /**
     * Menentukan jadwal banyak karyawan pada rentang tanggal (inklusif).
     * Karyawan harus satu perusahaan dan memuat kolom id, company_id, start_date, dan end_date.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, ResolvedShift>> [id karyawan][Y-m-d] => hasil
     */
    public function resolveRange(Collection $employees, string $from, string $to): array
    {
        if ($employees->isEmpty()) {
            return [];
        }

        $companyIds = $employees->pluck('company_id')->unique();
        if ($companyIds->count() !== 1) {
            throw new LogicException('Karyawan yang ditentukan jadwalnya harus berasal dari satu perusahaan.');
        }

        $companyId = (int) $companyIds->first();
        $dates = $this->dates($from, $to);
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Semua query memakai company_id eksplisit, sehingga hasilnya sama di web maupun konsol (scheduler, antrean)
        $rosters = ShiftRoster::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$from, $to])
            ->get(['employee_id', 'work_date', 'schedule_id'])
            ->keyBy(fn ($roster) => $roster->employee_id.'|'.$roster->work_date->toDateString());

        $individual = ScheduleAssignment::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $employeeIds)
            ->overlapping($from, $to)
            ->get()
            ->groupBy('employee_id');

        $memberships = DB::table('employee_group_members')
            ->whereIn('employee_id', $employeeIds)
            ->get(['group_id', 'employee_id'])
            ->groupBy('employee_id')
            ->map(fn (Collection $rows) => $rows->pluck('group_id')->map(fn ($id) => (int) $id)->all());

        $groupIds = $memberships->flatten()->unique()->values()->all();

        $groupAssignments = $groupIds === []
            ? collect()
            : ScheduleAssignment::withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $companyId)
                ->whereIn('group_id', $groupIds)
                ->overlapping($from, $to)
                ->get()
                ->groupBy('group_id');

        $default = WorkSchedule::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();

        $scheduleIds = collect()
            ->merge($rosters->pluck('schedule_id'))
            ->merge($individual->flatten()->pluck('schedule_id'))
            ->merge($groupAssignments->flatten()->pluck('schedule_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        /** @var Collection<int, WorkSchedule> $schedules */
        $schedules = WorkSchedule::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->whereIn('id', $scheduleIds)
            ->with('days')
            ->get()
            ->keyBy('id');

        if ($default !== null) {
            $default->loadMissing('days');
            $schedules->put($default->id, $default);
        }

        $holidays = Holiday::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->whereBetween('holiday_date', [$from, $to])
            ->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => $holiday->name]);

        $weekdays = [];
        foreach ($dates as $date) {
            $weekdays[$date] = Carbon::parse($date)->isoWeekday(); // Senin = 1 sampai Minggu = 7
        }

        $result = [];

        foreach ($employees as $employee) {
            $id = (int) $employee->id;
            $start = $employee->start_date->toDateString();
            $end = $employee->end_date?->toDateString();

            foreach ($dates as $date) {
                // Di luar masa kerja
                if ($date < $start || ($end !== null && $date > $end)) {
                    $result[$id][$date] = ResolvedShift::none('not_employed');
                    continue;
                }

                // 1. Roster: menang atas semuanya, termasuk hari libur dan hari bukan kerja
                $roster = $rosters->get($id.'|'.$date);
                if ($roster !== null) {
                    if ($roster->schedule_id === null) {
                        $result[$id][$date] = ResolvedShift::dayOff('roster', source: ResolvedShift::SOURCE_ROSTER);
                    } else {
                        $schedule = $schedules->get($roster->schedule_id);
                        $result[$id][$date] = $schedule === null
                            ? ResolvedShift::none('no_schedule')
                            : ResolvedShift::shift($schedule, ResolvedShift::SOURCE_ROSTER);
                    }
                    continue;
                }

                // 2. Penerapan individu
                $assignment = $individual->get($id, collect())->first(fn (ScheduleAssignment $a) => $this->covers($a, $date));
                $source = ResolvedShift::SOURCE_INDIVIDUAL;

                // 3. Penerapan kelompok: yang mulai paling baru menang, lalu ID terbesar
                if ($assignment === null) {
                    $assignment = collect($memberships->get($id, []))
                        ->flatMap(fn (int $groupId) => $groupAssignments->get($groupId, collect()))
                        ->filter(fn (ScheduleAssignment $a) => $this->covers($a, $date))
                        ->sort(fn ($a, $b) => [$b->effective_from->toDateString(), $b->id] <=> [$a->effective_from->toDateString(), $a->id])
                        ->first();
                    $source = ResolvedShift::SOURCE_GROUP;
                }

                $schedule = $assignment !== null ? $schedules->get($assignment->schedule_id) : null;

                // 4. Shift default perusahaan
                if ($schedule === null) {
                    $schedule = $default;
                    $source = ResolvedShift::SOURCE_DEFAULT;
                }

                if ($schedule === null) {
                    $result[$id][$date] = ResolvedShift::none('no_schedule');
                    continue;
                }

                $holiday = $holidays->get($date);

                if ($holiday !== null) {
                    $result[$id][$date] = ResolvedShift::dayOff('holiday', $schedule, $source, $holiday);
                } elseif (! $this->isWorkDay($schedule, $weekdays[$date])) {
                    $result[$id][$date] = ResolvedShift::dayOff('non_work_day', $schedule, $source);
                } else {
                    $result[$id][$date] = ResolvedShift::shift($schedule, $source);
                }
            }
        }

        return $result;
    }

    private function covers(ScheduleAssignment $assignment, string $date): bool
    {
        return $assignment->effective_from->toDateString() <= $date
            && ($assignment->effective_until === null || $assignment->effective_until->toDateString() >= $date);
    }

    // Hari yang tidak punya baris schedule_days dianggap hari kerja
    private function isWorkDay(WorkSchedule $schedule, int $weekday): bool
    {
        $day = $schedule->days->firstWhere('day_of_week', $weekday);

        return $day === null ? true : (bool) $day->is_work_day;
    }

    /** @return list<string> */
    private function dates(string $from, string $to): array
    {
        foreach ([$from, $to] as $date) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new InvalidArgumentException('Tanggal harus berformat Y-m-d.');
            }
        }

        if ($to < $from) {
            throw new InvalidArgumentException('Tanggal akhir tidak boleh sebelum tanggal awal.');
        }

        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= self::MAX_DAYS) {
            throw new InvalidArgumentException('Rentang tanggal maksimal '.self::MAX_DAYS.' hari.');
        }

        $dates = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $dates[] = $day->format('Y-m-d');
        }

        return $dates;
    }
}
