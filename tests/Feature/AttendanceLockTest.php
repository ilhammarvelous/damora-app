<?php

namespace Tests\Feature;

use App\Services\Schedule\AttendanceLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_days_has_the_columns_used_by_the_lock(): void
    {
        $this->assertTrue(
            Schema::hasColumns('attendance_days', ['employee_id', 'work_date']),
            'Tabel attendance_days harus punya kolom employee_id dan work_date. Bila namanya berbeda, sesuaikan App\Services\Schedule\AttendanceLock.',
        );
    }

    public function test_lock_queries_run_on_the_real_table(): void
    {
        $lock = new AttendanceLock();

        $this->assertFalse($lock->hasAttendance([1], '2026-01-01'));
        $this->assertFalse($lock->hasAttendance([1], '2026-01-01', '2026-12-31'));
        $this->assertSame([], $lock->lockedMap([1], '2026-01-01', '2026-01-31'));

        // Tanpa karyawan: tidak ada query dan tidak ada kunci
        $this->assertFalse($lock->hasAttendance([], '2026-01-01'));
        $this->assertSame([], $lock->lockedMap([], '2026-01-01', '2026-01-31'));
    }
}
