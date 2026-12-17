<?php

namespace App\Services\Schedule;

use App\Enums\WorkScheduleType;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Models\Scopes\CompanyScope;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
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
     * Jadwal banyak karyawan pada rentang tanggal (inklusif), dengan jumlah query tetap.
     * Karyawan harus satu perusahaan dan memuat id, company_id, work_schedule_id, start_date, dan end_date.
     *
     * Karyawan office: pola hari dari jam kerjanya; hari libur nasional dan hari nonaktif menjadi libur.
     * Karyawan shift: jadwal per tanggal dari employee_shifts; tanpa isian berarti belum dijadwalkan.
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

        $entries = EmployeeShift::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$from, $to])
            ->get(['employee_id', 'work_date', 'work_schedule_id'])
            ->keyBy(fn ($entry) => $entry->employee_id.'|'.$entry->work_date->toDateString());

        $scheduleIds = $employees->pluck('work_schedule_id')->merge($entries->pluck('work_schedule_id'))->filter()->unique()->values()->all();

        /** @var Collection<int, WorkSchedule> $schedules */
        $schedules = WorkSchedule::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->whereIn('id', $scheduleIds)
            ->with('days')
            ->get()
            ->keyBy('id');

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
            $own = $employee->work_schedule_id === null ? null : $schedules->get((int) $employee->work_schedule_id);
            $start = $employee->start_date->toDateString();
            $end = $employee->end_date?->toDateString();

            foreach ($dates as $date) {
                if ($date < $start || ($end !== null && $date > $end)) {
                    $result[$id][$date] = ResolvedShift::none('not_employed');
                    continue;
                }

                if ($own === null) {
                    $result[$id][$date] = ResolvedShift::none('no_schedule');
                    continue;
                }

                $holiday = $holidays->get($date);

                if ($own->type === WorkScheduleType::OFFICE) {
                    $day = $own->days->firstWhere('day_of_week', $weekdays[$date]);

                    $result[$id][$date] = match (true) {
                        $holiday !== null => ResolvedShift::dayOff('holiday', $own, ResolvedShift::SOURCE_OFFICE, $holiday),
                        $day === null || ! $day->is_active => ResolvedShift::dayOff('non_work_day', $own, ResolvedShift::SOURCE_OFFICE),
                        default => ResolvedShift::shift($own, ResolvedShift::SOURCE_OFFICE, $day),
                    };
                    continue;
                }

                // Karyawan shift: hanya yang tercatat di employee_shifts. Isian eksplisit menang atas hari libur.
                $entry = $entries->get($id.'|'.$date);

                if ($entry === null) {
                    $result[$id][$date] = $holiday !== null
                        ? ResolvedShift::dayOff('holiday', $own, ResolvedShift::SOURCE_SHIFT, $holiday)
                        : ResolvedShift::none('no_schedule');
                    continue;
                }

                $chosen = $entry->work_schedule_id === null ? null : $schedules->get((int) $entry->work_schedule_id);

                $result[$id][$date] = match (true) {
                    $entry->work_schedule_id === null => ResolvedShift::dayOff('shift_off', $own, ResolvedShift::SOURCE_SHIFT),
                    $chosen === null => ResolvedShift::none('no_schedule'),
                    default => ResolvedShift::shift($chosen, ResolvedShift::SOURCE_SHIFT, $chosen->days->first()),
                };
            }
        }

        return $result;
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
