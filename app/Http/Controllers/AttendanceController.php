<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\CreateAttendanceRecord;
use App\Actions\Attendance\DeleteAttendanceRecord;
use App\Actions\Attendance\UpdateAttendanceRecord;
use App\Http\Requests\StoreAttendanceRecordRequest;
use App\Http\Requests\UpdateAttendanceRecordRequest;
use App\Http\Resources\ArrayResource;
use App\Models\AttendanceDay;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\OvertimeRecord;
use App\Services\Attendance\AttendancePresenter;
use App\Services\Schedule\ShiftResolver;
use App\Support\CompanyTime;
use App\Support\DeviceInfo;
use App\Support\PeriodInput;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /**
     * Kehadiran harian: semua karyawan yang bekerja pada tanggal itu (bawaan hari ini),
     * lengkap dengan kehadiran, status, dan aksi yang tersedia.
     */
    public function index(Request $request, ShiftResolver $resolver): Response
    {
        Gate::authorize('viewAny', AttendanceDay::class);

        $timezone = $request->user()->company->timezone;
        $today = CompanyTime::today($timezone);
        $date = PeriodInput::date($request->query('date'))?->toDateString() ?? $today;
        $search = trim((string) $request->query('search', ''));
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE_OPTIONS, true) ? (int) $request->query('per_page') : 10;

        // Daftar mengikuti tanggal: yang sudah berhenti tetap tampil di hari ketika masih bekerja
        $employees = Employee::listing()
            ->with(['position:id,name', 'workSchedule:id,name,type'])
            ->where('employees.start_date', '<=', $date)
            ->where(fn ($query) => $query->whereNull('employees.end_date')->orWhere('employees.end_date', '>=', $date))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('employees.full_name', 'ilike', $like)->orWhere('employees.employee_code', 'ilike', $like));
            })
            ->orderBy('employees.full_name')
            ->paginate($perPage)
            ->withQueryString();

        $page = $employees->getCollection();
        $ids = $page->pluck('id')->map(fn ($id) => (int) $id)->all();
        $resolved = $resolver->resolveRange($page, $date, $date);

        $days = AttendanceDay::query()->whereIn('employee_id', $ids)->where('work_date', $date)
            ->with(['checkIn.location:id,name', 'checkOut', 'leaveRequest:id,kind,absence_label,start_date,end_date,reason'])->get()->keyBy('employee_id');

        [$lower, $upper] = AttendancePresenter::bounds($date, $date, $timezone);
        $overtime = OvertimeRecord::query()->whereIn('employee_id', $ids)->where('status', 'disetujui')
            ->where('starts_at', '>=', $lower)->where('starts_at', '<', $upper)->orderBy('starts_at')->get()->groupBy('employee_id');

        $placed = DB::table('location_employees as le')->join('locations as l', 'l.id', '=', 'le.location_id')
            ->whereIn('le.employee_id', $ids)->orderBy('l.name')->get(['le.employee_id', 'l.id', 'l.name', 'l.is_active'])->groupBy('employee_id');

        $employees->through(function (Employee $employee) use ($days, $resolved, $overtime, $placed, $date, $today, $timezone) {
            $day = $days->get($employee->id);
            $result = $resolved[$employee->id][$date];
            $status = AttendancePresenter::status($day, $result, $date, $today);
            $attended = $day !== null && $day->clock_in_at !== null;
            $places = collect($placed->get($employee->id, []));
            $leave = $status === 'izin' ? AttendancePresenter::leave($day?->leaveRequest) : null;

            return [
                'employee' => [
                    'id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'full_name' => $employee->full_name,
                    'position_name' => $employee->position?->name,
                    'photo_url' => $employee->photo_file_id === null ? null : route('employees.photo', $employee->id).'?v='.$employee->photo_file_id,
                ],
                // Kantor tempat absen; bila belum absen, kantor tempat karyawan ditempatkan
                'placement' => $attended ? $day->checkIn?->location?->name : ($places->pluck('name')->implode(', ') ?: null),
                'placed' => $places->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->name, 'is_active' => (bool) $p->is_active])->values(),
                'schedule' => AttendancePresenter::schedule($result, $employee->workSchedule),
                'attendance_id' => $attended ? $day->id : null,
                'check_in' => AttendancePresenter::log($day?->checkIn, $timezone),
                'check_out' => AttendancePresenter::log($day?->checkOut, $timezone),
                'status' => $status,
                'status_label' => $status === null ? null : ($leave['absence_label'] ?? AttendancePresenter::LABELS[$status]),
                'leave' => $leave,
                'late_minutes' => $attended ? $day->late_minutes : 0,
                'early_leave_minutes' => $attended ? $day->early_leave_minutes : 0,
                'overtime' => $overtime->get($employee->id, collect())->map(fn ($o) => AttendancePresenter::overtime($o, $timezone))->values(),
                // Belum absen: kartu presensi dan tambah. Sudah absen: kartu, ubah, hapus. Izin: hanya kartu.
                'can_add' => ! $attended && ! ($day?->isLeave() ?? false),
                'can_edit' => $attended,
                'can_delete' => $attended,
            ];
        });

        return Inertia::render('attendance/index', [
            'rows' => ArrayResource::collection($employees),
            'date' => $date,
            'today' => $today,
            'filters' => ['search' => $search, 'per_page' => $perPage],
        ]);
    }

    // Data lengkap satu kehadiran untuk dialog ubah (waktu, status, foto, posisi masuk dan pulang, lembur)
    public function show(Request $request, AttendanceDay $attendanceDay): JsonResponse
    {
        Gate::authorize('view', $attendanceDay);

        $timezone = $request->user()->company->timezone;
        $attendanceDay->load(['employee:id,employee_code,full_name', 'checkIn.location', 'checkOut', 'schedule:id,name,type']);

        $in = $attendanceDay->checkIn;
        $out = $attendanceDay->checkOut;
        abort_if($in === null, 404);

        $date = $attendanceDay->work_date->toDateString();
        [$lower, $upper] = AttendancePresenter::bounds($date, $date, $timezone);
        $overtime = OvertimeRecord::query()->where('employee_id', $attendanceDay->employee_id)->where('status', 'disetujui')
            ->where('starts_at', '>=', $lower)->where('starts_at', '<', $upper)->orderBy('starts_at')->get();
        $linked = $overtime->firstWhere('attendance_day_id', $attendanceDay->id);

        $local = fn (?CarbonInterface $at) => $at?->toImmutable()->setTimezone($timezone)->format(CompanyTime::INPUT_FORMAT);
        $side = fn (?AttendanceLog $log, string $type) => $log === null ? null : [
            'point' => $log->latitude === null ? null : [
                'latitude' => (float) $log->latitude,
                'longitude' => (float) $log->longitude,
                'accuracy_m' => $log->gps_accuracy_m === null ? null : (float) $log->gps_accuracy_m,
                'distance_m' => $log->distance_m === null ? null : (float) $log->distance_m,
                'within_geofence' => $log->within_geofence,
            ],
            'photo_url' => $log->photo_file_id === null ? null : route('attendance.photo', [$attendanceDay->id, $type]).'?v='.$log->photo_file_id,
            'platform' => DeviceInfo::platform($log->device_info),
            'platform_label' => DeviceInfo::platformLabel($log->device_info),
            'device' => DeviceInfo::summary($log->device_info),
        ];

        $location = $in->location;

        return response()->json([
            'id' => $attendanceDay->id,
            'employee' => ['id' => $attendanceDay->employee->id, 'employee_code' => $attendanceDay->employee->employee_code, 'full_name' => $attendanceDay->employee->full_name],
            'date' => $date,
            'location' => [
                'id' => $location->id,
                'name' => $location->name,
                'gps_mode' => $location->gps_mode->value,
                'latitude' => $location->latitude === null ? null : (float) $location->latitude,
                'longitude' => $location->longitude === null ? null : (float) $location->longitude,
                'radius_m' => $location->radius_m,
            ],
            'clock_in_at' => $local($attendanceDay->clock_in_at),
            'clock_out_at' => $local($attendanceDay->clock_out_at),
            'adjustment' => $attendanceDay->adjustment->value,
            'status' => $attendanceDay->status->value,
            'late_minutes' => $attendanceDay->late_minutes,
            'early_leave_minutes' => $attendanceDay->early_leave_minutes,
            'work_minutes' => $attendanceDay->work_minutes,
            'schedule' => $attendanceDay->schedule === null ? null : ['name' => $attendanceDay->schedule->name, 'type' => $attendanceDay->schedule->type->value],
            'check_in' => $side($in, 'masuk'),
            'check_out' => $side($out, 'pulang'),
            // Lembur yang dicatat bersama kehadiran ini (bisa diubah); lembur lain pada tanggal itu hanya ditampilkan
            'overtime' => $linked === null ? null : ['starts_at' => $local($linked->starts_at), 'ends_at' => $local($linked->ends_at), 'reason' => $linked->reason],
            'other_overtime' => $overtime->reject(fn ($o) => $linked !== null && $o->id === $linked->id)->map(fn ($o) => AttendancePresenter::overtime($o, $timezone))->values(),
        ]);
    }

    public function store(StoreAttendanceRecordRequest $request, CreateAttendanceRecord $action): RedirectResponse
    {
        $action->execute(
            $request->user(),
            $request->validated(),
            $request->file('photo_in'),
            $request->file('photo_out'),
            DeviceInfo::normalize($request->userAgent()),
            $request->ip(),
        );

        return back()->with('success', 'Kehadiran berhasil ditambahkan.');
    }

    public function update(UpdateAttendanceRecordRequest $request, AttendanceDay $attendanceDay, UpdateAttendanceRecord $action): RedirectResponse
    {
        $action->execute(
            $request->user(),
            $attendanceDay,
            $request->validated(),
            $request->file('photo_in'),
            $request->file('photo_out'),
            DeviceInfo::normalize($request->userAgent()),
            $request->ip(),
        );

        return back()->with('success', 'Kehadiran berhasil diperbarui.');
    }

    public function destroy(Request $request, AttendanceDay $attendanceDay, DeleteAttendanceRecord $action): RedirectResponse
    {
        Gate::authorize('delete', $attendanceDay);

        $action->execute($request->user(), $attendanceDay);

        return back()->with('success', 'Kehadiran berhasil dihapus.');
    }
}
