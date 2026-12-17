<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\WorkSchedule;
use App\Support\CompanyTime;
use App\Support\WorkTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeeScheduleController extends Controller
{
    private const DAY_NAMES = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    private const UPCOMING_LIMIT = 31;

    public function __invoke(Request $request, Employee $employee): JsonResponse
    {
        Gate::authorize('view', $employee);

        $today = CompanyTime::today($request->user()->company->timezone);
        $employee->loadMissing(['position:id,name', 'department:id,name']);

        $locations = $employee->locations()->orderBy('locations.name')->get()->map(fn ($location) => [
            'id' => $location->id,
            'name' => $location->name,
            'gps_mode' => $location->gps_mode->value,
            'gps_mode_label' => $location->gps_mode->label(),
            'address' => $location->address,
            'landmark' => $location->landmark,
            'radius_m' => $location->radius_m,
            'is_active' => $location->is_active,
            'maps_url' => $location->isFlexible() ? null : 'https://www.google.com/maps?q='.$location->latitude.','.$location->longitude,
        ])->values();

        $schedule = $employee->work_schedule_id === null
            ? null
            : WorkSchedule::query()->with('days')->find($employee->work_schedule_id);

        $regular = null;
        $shifts = [];

        if ($schedule?->isOffice()) {
            $byDay = $schedule->days->keyBy('day_of_week');
            $days = collect(self::DAY_NAMES)->map(function (string $name, int $weekday) use ($byDay) {
                $day = $byDay->get($weekday);
                $active = $day !== null && $day->is_active;

                return [
                    'weekday' => $weekday,
                    'name' => $name,
                    'is_work_day' => $active,
                    'start_time' => $active ? $day->hm('start_time') : null,
                    'end_time' => $active ? $day->hm('end_time') : null,
                    'break_start_time' => $active ? $day->hm('break_start_time') : null,
                    'break_end_time' => $active ? $day->hm('break_end_time') : null,
                    'check_in_open_minutes' => $active ? $day->check_in_open_minutes : null,
                    'late_tolerance_minutes' => $active ? $day->late_tolerance_minutes : null,
                    'crosses_midnight' => $active ? $day->crosses_midnight : false,
                ];
            })->values();

            $regular = [
                'name' => $schedule->name,
                'days' => $days,
                'work_days' => $days->where('is_work_day', true)->count(),
                'total_label' => WorkTime::format($schedule->totalMinutes()),
            ];
        }

        // Karyawan shift: jadwal yang sudah disetujui dari hari ini ke depan (work_schedule_id kosong = libur)
        if ($schedule?->isShift()) {
            $shifts = EmployeeShift::query()
                ->with('workSchedule.days')
                ->where('employee_id', $employee->id)
                ->where('work_date', '>=', $today)
                ->orderBy('work_date')
                ->limit(self::UPCOMING_LIMIT)
                ->get()
                ->map(function (EmployeeShift $entry) {
                    $day = $entry->workSchedule?->days->first();

                    return [
                        'date' => $entry->work_date->toDateString(),
                        'is_off' => $entry->work_schedule_id === null,
                        'name' => $entry->workSchedule?->name,
                        'start_time' => $day?->hm('start_time'),
                        'end_time' => $day?->hm('end_time'),
                    ];
                })->values()->all();
        }

        return response()->json([
            'employee' => [
                'id' => $employee->id,
                'full_name' => $employee->full_name,
                'employee_code' => $employee->employee_code,
                'phone' => $employee->phone,
                'position_name' => $employee->position?->name,
                'department_name' => $employee->department?->name,
                'photo_url' => $employee->photo_file_id === null ? null : route('employees.photo', $employee->id).'?v='.$employee->photo_file_id,
            ],
            'locations' => $locations,
            'schedule' => $schedule === null ? null : [
                'id' => $schedule->id,
                'name' => $schedule->name,
                'type' => $schedule->type->value,
                'type_label' => $schedule->type->label(),
            ],
            'regular' => $regular,   // hanya untuk jam kerja Office
            'shifts' => $shifts,     // hanya untuk jam kerja Shift
        ]);
    }
}
