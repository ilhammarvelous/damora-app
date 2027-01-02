<?php

namespace App\Http\Controllers;

use App\Enums\Gender;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\OvertimeRecord;
use App\Services\Attendance\AttendancePresenter;
use App\Services\Schedule\ShiftResolver;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceCardController extends Controller
{
    /**
     * Kartu presensi satu karyawan untuk satu bulan (bawaan bulan berjalan). Query: month, year.
     * Pembagian sisi (1-15, 16-31, 1-31, dua sisi) dilakukan di tampilan.
     */
    public function __invoke(Request $request, Employee $employee, ShiftResolver $resolver): JsonResponse
    {
        Gate::authorize('view', $employee);

        $timezone = $request->user()->company->timezone;
        $today = CompanyTime::today($timezone);
        $month = (int) $request->query('month');
        $year = (int) $request->query('year');
        $first = $month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2099
            ? CarbonImmutable::create($year, $month, 1)
            : CarbonImmutable::parse($today)->startOfMonth();
        $from = $first->toDateString();
        $to = $first->endOfMonth()->toDateString();

        $employee->loadMissing(['position:id,name', 'department:id,name']);

        $resolved = $resolver->resolveRange(collect([$employee]), $from, $to)[$employee->id];
        $days = AttendanceDay::query()->where('employee_id', $employee->id)->whereBetween('work_date', [$from, $to])
            ->with('leaveRequest:id,absence_label')->get()
            ->keyBy(fn ($d) => $d->work_date->toDateString());

        [$lower, $upper] = AttendancePresenter::bounds($from, $to, $timezone);
        $overtime = OvertimeRecord::query()->where('employee_id', $employee->id)->where('status', 'disetujui')
            ->where('starts_at', '>=', $lower)->where('starts_at', '<', $upper)->orderBy('starts_at')->get()
            ->groupBy(fn ($o) => $o->starts_at->toImmutable()->setTimezone($timezone)->toDateString());

        $rows = [];
        $summary = ['work_days' => 0, 'work_minutes' => 0, 'late_minutes' => 0, 'early_leave_minutes' => 0, 'overtime_minutes' => 0, 'absent_days' => 0, 'leave_days' => 0];

        foreach ($resolved as $date => $result) {
            $day = $days->get($date);
            $status = AttendancePresenter::status($day, $result, $date, $today);
            $attended = $day !== null && $day->clock_in_at !== null;
            $dayOvertime = $overtime->get($date, collect());
            $weekday = CarbonImmutable::parse($date)->isoWeekday();

            if ($attended) {
                $summary['work_days']++;
                $summary['work_minutes'] += (int) $day->work_minutes;
                $summary['late_minutes'] += (int) $day->late_minutes;
                $summary['early_leave_minutes'] += (int) $day->early_leave_minutes;
            }

            $summary['overtime_minutes'] += (int) $dayOvertime->sum('duration_minutes');
            $summary['absent_days'] += $status === 'alpa' ? 1 : 0;
            $summary['leave_days'] += $status === 'izin' ? 1 : 0;

            $rows[] = [
                'date' => $date,
                'day' => (int) substr($date, 8, 2),
                'weekday' => $weekday,
                'is_weekend' => $weekday >= 6,
                'holiday' => $result->holidayName,
                'check_in' => $day?->clock_in_at?->toImmutable()->setTimezone($timezone)->format('H:i'),
                'check_out' => $day?->clock_out_at?->toImmutable()->setTimezone($timezone)->format('H:i'),
                'total_minutes' => $attended ? $day->work_minutes : null,
                'late_minutes' => $attended ? (int) $day->late_minutes : 0,
                'early_leave_minutes' => $attended ? (int) $day->early_leave_minutes : 0,
                // hadir, pulang_cepat, izin, alpa, belum_presensi, libur; null di luar masa kerja
                'status' => $status,
                'status_label' => $status === null ? null : ($status === 'izin' ? ($day?->leaveRequest?->absence_label ?? AttendancePresenter::LABELS[$status]) : AttendancePresenter::LABELS[$status]),
                'overtime' => $dayOvertime->isEmpty() ? null : [
                    'start_time' => $dayOvertime->first()->starts_at->toImmutable()->setTimezone($timezone)->format('H:i'),
                    'end_time' => $dayOvertime->last()->ends_at->toImmutable()->setTimezone($timezone)->format('H:i'),
                    'minutes' => (int) $dayOvertime->sum('duration_minutes'),
                ],
            ];
        }

        return response()->json([
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'gender' => $employee->gender,
                'gender_label' => Gender::tryFrom((string) $employee->gender)?->label(),
                'department_name' => $employee->department?->name,
                'position_name' => $employee->position?->name,
            ],
            'month' => ['year' => $first->year, 'month' => $first->month, 'from' => $from, 'to' => $to, 'days_in_month' => $first->daysInMonth],
            'summary' => $summary,
            'days' => $rows,
        ]);
    }
}
