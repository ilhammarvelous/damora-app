<?php

use App\Http\Controllers\LocationController;
use App\Http\Controllers\WorkScheduleController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeePhotoController;
use App\Http\Controllers\EmployeeGroupController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\ScheduleAssignmentController;
use App\Http\Controllers\ShiftRosterController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\LeaveAttachmentController;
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
        ->only(['index', 'store', 'update']);

    Route::patch('lokasi-kantor/{location}/status', [LocationController::class, 'updateStatus'])
        ->name('locations.status');

    Route::resource('shift-kerja', WorkScheduleController::class)
        ->parameters(['shift-kerja' => 'workSchedule'])
        ->names('work-schedules')
        ->only(['index', 'store', 'update']);

    Route::patch('shift-kerja/{workSchedule}/status', [WorkScheduleController::class, 'updateStatus'])
        ->name('work-schedules.status');

    Route::resource('karyawan', EmployeeController::class)
        ->parameters(['karyawan' => 'employee'])
        ->names('employees')
        ->only(['index', 'store', 'update']);

    Route::patch('karyawan/{employee}/status', [EmployeeController::class, 'updateStatus'])->name('employees.status');
    Route::post('karyawan/{employee}/foto-wajah', [EmployeeController::class, 'replaceFace'])->name('employees.face');
    Route::post('karyawan/{employee}/reset-kata-sandi', [EmployeeController::class, 'resetPassword'])->name('employees.password');
    Route::get('karyawan/{employee}/foto', EmployeePhotoController::class)->name('employees.photo');

    Route::resource('hari-libur', HolidayController::class)
        ->parameters(['hari-libur' => 'holiday'])
        ->names('holidays')
        ->only(['index', 'store', 'update', 'destroy']);

    Route::resource('kelompok-karyawan', EmployeeGroupController::class)
        ->parameters(['kelompok-karyawan' => 'employeeGroup'])
        ->names('employee-groups')
        ->only(['index', 'store', 'update', 'destroy']);

    Route::put('kelompok-karyawan/{employeeGroup}/anggota', [EmployeeGroupController::class, 'updateMembers'])
        ->name('employee-groups.members');

    Route::resource('penerapan-shift', ScheduleAssignmentController::class)
        ->parameters(['penerapan-shift' => 'scheduleAssignment'])
        ->names('schedule-assignments')
        ->only(['index', 'store', 'destroy']);

    Route::patch('penerapan-shift/{scheduleAssignment}/akhiri', [ScheduleAssignmentController::class, 'end'])
        ->name('schedule-assignments.end');

    Route::get('roster', [ShiftRosterController::class, 'index'])->name('rosters.index');
    Route::put('roster', [ShiftRosterController::class, 'update'])->name('rosters.update');

    Route::resource('penugasan', AssignmentController::class)
        ->parameters(['penugasan' => 'assignment'])
        ->names('assignments')
        ->only(['index', 'store', 'update']);

    Route::patch('penugasan/{assignment}/batalkan', [AssignmentController::class, 'cancel'])->name('assignments.cancel');

    Route::resource('jenis-izin', LeaveTypeController::class)
        ->parameters(['jenis-izin' => 'leaveType'])
        ->names('leave-types')
        ->only(['index', 'store', 'update']);

    Route::patch('jenis-izin/{leaveType}/status', [LeaveTypeController::class, 'updateStatus'])->name('leave-types.status');

    Route::resource('izin', LeaveRequestController::class)
        ->parameters(['izin' => 'leaveRequest'])
        ->names('leave-requests')
        ->only(['index', 'store']);

    Route::patch('izin/{leaveRequest}/keputusan', [LeaveRequestController::class, 'decide'])->name('leave-requests.decide');
    Route::patch('izin/{leaveRequest}/batalkan', [LeaveRequestController::class, 'cancel'])->name('leave-requests.cancel');
    Route::get('izin/{leaveRequest}/lampiran', LeaveAttachmentController::class)->name('leave-requests.attachment');
});
