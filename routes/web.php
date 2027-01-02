<?php

use App\Http\Controllers\AttendanceCardController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceHistoryController;
use App\Http\Controllers\AttendancePhotoController;
use App\Http\Controllers\AttendanceRecapController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\WorkScheduleController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeePhotoController;
use App\Http\Controllers\EmployeeScheduleController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\ScheduleBoardController;
use App\Http\Controllers\ShiftSubmissionController;
use App\Http\Controllers\WorkScheduleEmployeeController;
use App\Http\Controllers\DeductionRuleController;
use App\Http\Controllers\PayRateController;
use App\Http\Controllers\LocationEmployeeController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\EmploymentStatusController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\PositionEmployeeController;
use App\Http\Controllers\OvertimeAttachmentController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\LeaveAttachmentController;
use App\Http\Controllers\LeaveBalanceController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveTypeController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// SEMENTARA: masuk otomatis sebagai owner seeder. Hapus bila halaman login sudah ada.
if (app()->isLocal()) {
    Route::get('/dev/masuk', function () {
        $owner = User::whereRaw('lower(email) = ?', ['owner@damora.test'])->firstOrFail();

        Auth::login($owner);
        request()->session()->regenerate();

        return redirect('/');
    })->name('dev.login');
}

Route::middleware('auth')->group(function () {
    Route::get('/', fn () => Inertia::render('welcome'));

    Route::resource('lokasi-kantor', LocationController::class)
        ->parameters(['lokasi-kantor' => 'location'])
        ->names('locations')
        ->only(['index', 'store', 'update', 'destroy']);

    Route::patch('lokasi-kantor/{location}/status', [LocationController::class, 'updateStatus'])->name('locations.status');

    Route::get('lokasi-kantor/{location}/karyawan', [LocationEmployeeController::class, 'index'])->name('locations.employees.index');
    Route::get('lokasi-kantor/{location}/karyawan/calon', [LocationEmployeeController::class, 'candidates'])->name('locations.employees.candidates');
    Route::post('lokasi-kantor/{location}/karyawan', [LocationEmployeeController::class, 'store'])->name('locations.employees.store');
    Route::delete('lokasi-kantor/{location}/karyawan/{employee}', [LocationEmployeeController::class, 'destroy'])->name('locations.employees.destroy');

    Route::resource('departemen', DepartmentController::class)
        ->parameters(['departemen' => 'department'])->names('departments')->only(['index', 'store', 'update', 'destroy']);

    Route::resource('jabatan', PositionController::class)
        ->parameters(['jabatan' => 'position'])->names('positions')->only(['index', 'store', 'update', 'destroy']);

    Route::get('jabatan/{position}/karyawan', [PositionEmployeeController::class, 'index'])->name('positions.employees.index');
    Route::get('jabatan/{position}/karyawan/calon', [PositionEmployeeController::class, 'candidates'])->name('positions.employees.candidates');
    Route::post('jabatan/{position}/karyawan', [PositionEmployeeController::class, 'store'])->name('positions.employees.store');
    Route::delete('jabatan/{position}/karyawan/{employee}', [PositionEmployeeController::class, 'destroy'])->name('positions.employees.destroy');

    Route::resource('status-karyawan', EmploymentStatusController::class)
        ->parameters(['status-karyawan' => 'employmentStatus'])->names('employment-statuses')->only(['index', 'store', 'update', 'destroy']);

    Route::resource('divisi', DivisionController::class)
        ->parameters(['divisi' => 'division'])->names('divisions')->only(['index', 'store', 'update', 'destroy']);

    Route::resource('karyawan', EmployeeController::class)
        ->parameters(['karyawan' => 'employee'])
        ->names('employees')
        ->only(['index', 'show', 'store', 'update', 'destroy']);

    Route::patch('karyawan/{employee}/status', [EmployeeController::class, 'updateStatus'])->name('employees.status');
    Route::post('karyawan/{employee}/reset-kata-sandi', [EmployeeController::class, 'resetPassword'])->name('employees.password');
    Route::get('karyawan/{employee}/foto', EmployeePhotoController::class)->name('employees.photo');
    Route::get('karyawan/{employee}/jadwal', EmployeeScheduleController::class)->name('employees.schedule');

    Route::get('kehadiran', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('kehadiran/riwayat', [AttendanceHistoryController::class, 'index'])->name('attendance.history');
    Route::get('kehadiran/rekap', [AttendanceRecapController::class, 'index'])->name('attendance.recap');
    Route::get('kehadiran/kartu/{employee}', AttendanceCardController::class)->whereNumber('employee')->name('attendance.card');
    Route::post('kehadiran', [AttendanceController::class, 'store'])->name('attendance.store');
    Route::get('kehadiran/{attendanceDay}', [AttendanceController::class, 'show'])->whereNumber('attendanceDay')->name('attendance.show');
    Route::put('kehadiran/{attendanceDay}', [AttendanceController::class, 'update'])->whereNumber('attendanceDay')->name('attendance.update');
    Route::delete('kehadiran/{attendanceDay}', [AttendanceController::class, 'destroy'])->whereNumber('attendanceDay')->name('attendance.destroy');
    Route::get('kehadiran/{attendanceDay}/foto/{type}', AttendancePhotoController::class)->whereNumber('attendanceDay')->where('type', 'masuk|pulang')->name('attendance.photo');

    // Jadwal Kerja (papan mingguan) dan pengajuan jadwal shift
    Route::get('jadwal-kerja', [ScheduleBoardController::class, 'index'])->name('schedule-board.index');
    Route::get('jadwal-kerja/ajukan', [ShiftSubmissionController::class, 'create'])->name('shift-submissions.create');
    Route::post('jadwal-kerja/ajukan', [ShiftSubmissionController::class, 'store'])->name('shift-submissions.store');

    // Persetujuan Jadwal Kerja
    Route::get('persetujuan-jadwal', [ShiftSubmissionController::class, 'index'])->name('shift-submissions.index');
    Route::get('persetujuan-jadwal/{shiftSubmission}', [ShiftSubmissionController::class, 'show'])->name('shift-submissions.show');
    Route::post('persetujuan-jadwal/{shiftSubmission}/setujui', [ShiftSubmissionController::class, 'approve'])->name('shift-submissions.approve');
    Route::post('persetujuan-jadwal/{shiftSubmission}/tolak', [ShiftSubmissionController::class, 'reject'])->name('shift-submissions.reject');

    // Master Jam Kerja
    Route::resource('jam-kerja', WorkScheduleController::class)
        ->parameters(['jam-kerja' => 'workSchedule'])->names('work-schedules')->only(['index', 'store', 'update', 'destroy']);

    Route::get('jam-kerja/{workSchedule}/karyawan', [WorkScheduleEmployeeController::class, 'index'])->name('work-schedules.employees.index');
    Route::get('jam-kerja/{workSchedule}/karyawan/calon', [WorkScheduleEmployeeController::class, 'candidates'])->name('work-schedules.employees.candidates');
    Route::post('jam-kerja/{workSchedule}/karyawan', [WorkScheduleEmployeeController::class, 'store'])->name('work-schedules.employees.store');
    Route::delete('jam-kerja/{workSchedule}/karyawan/{employee}', [WorkScheduleEmployeeController::class, 'destroy'])->name('work-schedules.employees.destroy');

    Route::get('lembur', [OvertimeController::class, 'index'])->name('overtime.index');
    Route::post('lembur', [OvertimeController::class, 'store'])->name('overtime.store');
    Route::get('lembur/{overtimeRecord}/lampiran', OvertimeAttachmentController::class)->name('overtime.attachment');
    Route::post('lembur/{overtimeRecord}/setujui', [OvertimeController::class, 'approve'])->name('overtime.approve');
    Route::post('lembur/{overtimeRecord}/tolak', [OvertimeController::class, 'reject'])->name('overtime.reject');
    Route::delete('lembur/{overtimeRecord}', [OvertimeController::class, 'destroy'])->name('overtime.destroy');

    Route::get('izin', [LeaveRequestController::class, 'index'])->name('leave-requests.index');
    Route::post('izin', [LeaveRequestController::class, 'store'])->name('leave-requests.store');
    Route::get('izin/sisa-cuti', [LeaveBalanceController::class, 'index'])->name('leave-balance.index');
    Route::put('izin/sisa-cuti/{employee}', [LeaveBalanceController::class, 'update'])->whereNumber('employee')->name('leave-balance.update');

    Route::get('izin/pengaturan', [LeaveTypeController::class, 'index'])->name('leave-types.index');
    Route::post('izin/pengaturan/jenis', [LeaveTypeController::class, 'store'])->name('leave-types.store');
    Route::put('izin/pengaturan/jenis/{leaveType}', [LeaveTypeController::class, 'update'])->whereNumber('leaveType')->name('leave-types.update');
    Route::delete('izin/pengaturan/jenis/{leaveType}', [LeaveTypeController::class, 'destroy'])->whereNumber('leaveType')->name('leave-types.destroy');
    Route::put('izin/pengaturan/hak', [LeaveTypeController::class, 'settings'])->name('leave-settings.update');

    Route::get('izin/{leaveRequest}', [LeaveRequestController::class, 'show'])->whereNumber('leaveRequest')->name('leave-requests.show');
    Route::put('izin/{leaveRequest}', [LeaveRequestController::class, 'update'])->whereNumber('leaveRequest')->name('leave-requests.update');
    Route::post('izin/{leaveRequest}/setujui', [LeaveRequestController::class, 'approve'])->whereNumber('leaveRequest')->name('leave-requests.approve');
    Route::post('izin/{leaveRequest}/tolak', [LeaveRequestController::class, 'reject'])->whereNumber('leaveRequest')->name('leave-requests.reject');
    Route::post('izin/{leaveRequest}/batalkan', [LeaveRequestController::class, 'cancel'])->whereNumber('leaveRequest')->name('leave-requests.cancel');
    Route::delete('izin/{leaveRequest}', [LeaveRequestController::class, 'destroy'])->whereNumber('leaveRequest')->name('leave-requests.destroy');
    Route::get('izin/{leaveRequest}/lampiran', LeaveAttachmentController::class)->whereNumber('leaveRequest')->name('leave-requests.attachment');

    Route::resource('hari-libur', HolidayController::class)
        ->parameters(['hari-libur' => 'holiday'])
        ->names('holidays')
        ->only(['index', 'store', 'update', 'destroy']);

    Route::resource('tarif-gaji', PayRateController::class)
        ->parameters(['tarif-gaji' => 'payRate'])
        ->names('pay-rates')
        ->only(['index', 'store', 'destroy']);

    Route::resource('aturan-potongan', DeductionRuleController::class)
        ->parameters(['aturan-potongan' => 'deductionRule'])
        ->names('deduction-rules')
        ->only(['index', 'store', 'destroy']);
});
