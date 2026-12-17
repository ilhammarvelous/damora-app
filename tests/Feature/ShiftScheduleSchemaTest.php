<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class ShiftScheduleSchemaTest extends TestCase
{
    use CreatesLocations;
    use CreatesTenants;
    use CreatesWorkSchedules;
    use RefreshDatabase;

    // Basis data harus menolak; transaksi bersarang (savepoint) menjaga pengujian tetap berjalan
    private function assertRejected(callable $callback): void
    {
        try {
            DB::transaction($callback);
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Basis data seharusnya menolak data ini.');
    }

    public function test_submission_rules_are_enforced_by_the_database(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $location = $this->insertLocation($company);
        $insert = fn (array $o = []) => DB::table('shift_submissions')->insertGetId(array_merge([
            'company_id' => $company->id, 'location_id' => $location, 'start_date' => '2026-12-07', 'end_date' => '2026-12-13',
            'manpower' => 2, 'status' => 'menunggu', 'submitted_by' => $owner->id,
        ], $o));

        $insert();
        $insert(['status' => 'ditolak', 'decided_by' => $owner->id, 'decided_at' => now()]);

        $this->assertRejected(fn () => $insert(['status' => 'aneh']));
        $this->assertRejected(fn () => $insert(['end_date' => '2026-12-01']));
        $this->assertRejected(fn () => $insert(['manpower' => 0]));
        $this->assertRejected(fn () => $insert(['status' => 'disetujui']));                              // keputusan tanpa pemutus
        $this->assertRejected(fn () => $insert(['status' => 'disetujui', 'decided_by' => $owner->id])); // keputusan tanpa waktu

        $this->assertSame(2, DB::table('shift_submissions')->count());
    }

    public function test_entries_and_applied_shifts_are_unique_and_company_safe(): void
    {
        $company = $this->createCompany('PT A');
        $other = $this->createCompany('PT B');
        $owner = $this->createOwner($company);
        $employee = $this->insertEmployee($company, $owner, 'K001', true);
        $shift = $this->makeShiftHours($company);
        $foreignShift = $this->makeShiftHours($other, 'Milik B');
        $submission = $this->insertSubmission($company, $owner->id, '2026-12-07', '2026-12-13');

        $this->insertSubmissionEntry($submission, $employee, '2026-12-07', $shift->id);
        $this->insertSubmissionEntry($submission, $employee, '2026-12-08', null); // libur
        $this->assertRejected(fn () => $this->insertSubmissionEntry($submission, $employee, '2026-12-07', null));
        $this->assertRejected(fn () => $this->insertSubmissionEntry($submission, $employee, '2026-12-09', 999999));

        $this->insertEmployeeShift($company, $employee, '2026-12-07', $shift->id, $owner->id);
        $this->insertEmployeeShift($company, $employee, '2026-12-08', null, $owner->id);
        $this->assertRejected(fn () => $this->insertEmployeeShift($company, $employee, '2026-12-07', $shift->id, $owner->id));      // satu jadwal per karyawan per tanggal
        $this->assertRejected(fn () => $this->insertEmployeeShift($company, $employee, '2026-12-09', $foreignShift->id, $owner->id)); // jam kerja milik perusahaan lain

        $this->assertSame(2, DB::table('employee_shifts')->count());
    }

    public function test_work_schedule_days_match_the_schedule_type(): void
    {
        $company = $this->createCompany('PT A');
        $office = $this->makeOffice($company);
        $shift = $this->makeShiftHours($company);
        $insert = fn (int $schedule, string $type, int $day, ?string $breakStart = null, ?string $breakEnd = null, int $minutes = 480) => DB::table('work_schedule_days')->insert(
            array_merge($this->dayRow($schedule, $type, $day, true, '08:00', '17:00', $breakStart, $breakEnd), ['work_minutes' => $minutes]),
        );

        $this->assertRejected(fn () => $insert($office->id, 'office', 1));                    // hari kembar
        $this->assertRejected(fn () => $insert($shift->id, 'shift', 1));                      // jam Shift hanya satu baris (hari 0)
        $this->assertRejected(fn () => $insert($office->id, 'shift', 0));                     // tipe baris harus sama dengan tipe jam kerja
        $this->assertRejected(fn () => $insert($shift->id, 'office', 3));
        $this->assertRejected(fn () => $insert($office->id, 'office', 8));                    // hari di luar 1 sampai 7
        $this->assertRejected(fn () => DB::table('work_schedule_days')->where('work_schedule_id', $office->id)->where('day_of_week', 1)->update(['break_start_time' => '12:00', 'break_end_time' => null]));
        $this->assertRejected(fn () => DB::table('work_schedule_days')->where('work_schedule_id', $office->id)->where('day_of_week', 1)->update(['work_minutes' => 0]));

        $this->assertSame(7, DB::table('work_schedule_days')->where('work_schedule_id', $office->id)->count());
        $this->assertSame(1, DB::table('work_schedule_days')->where('work_schedule_id', $shift->id)->count());
    }
}
