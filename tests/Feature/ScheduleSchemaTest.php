<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\EmployeeGroup;
use App\Models\Holiday;
use App\Models\ScheduleAssignment;
use App\Models\ShiftRoster;
use App\Models\WorkSchedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ScheduleSchemaTest extends TestCase
{
    use CreatesTenants;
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

    private function schedule(Company $company, string $name = 'Shift'): WorkSchedule
    {
        $schedule = new WorkSchedule();
        $schedule->forceFill([
            'company_id' => $company->id, 'name' => $name, 'clock_in_time' => '08:00:00', 'clock_out_time' => '16:00:00',
            'crosses_midnight' => false, 'is_default' => false, 'is_active' => true,
        ])->save();

        return $schedule;
    }

    private function employeeId(Company $company, string $code): int
    {
        $account = $this->createUser($company, UserRole::EMPLOYEE, strtolower($code).'@x.test');

        return DB::table('employees')->insertGetId([
            'company_id' => $company->id, 'user_id' => $account->id, 'employee_code' => $code,
            'full_name' => 'Karyawan '.$code, 'category' => 'staf_kantor', 'start_date' => '2020-01-01', 'status' => 'nonaktif',
        ]);
    }

    private function groupId(Company $company, string $name): int
    {
        return DB::table('employee_groups')->insertGetId(['company_id' => $company->id, 'name' => $name]);
    }

    /** @return array<string, mixed> */
    private function row(Company $company, WorkSchedule $schedule, array $override): array
    {
        return array_merge([
            'company_id' => $company->id, 'schedule_id' => $schedule->id,
            'employee_id' => null, 'group_id' => null,
            'effective_from' => '2026-01-01', 'effective_until' => null,
        ], $override);
    }

    public function test_employee_assignments_cannot_overlap(): void
    {
        $company = $this->createCompany('PT A');
        $schedule = $this->schedule($company);
        $e1 = $this->employeeId($company, 'K001');
        $e2 = $this->employeeId($company, 'K002');
        $insert = fn (array $o) => DB::table('schedule_assignments')->insert($this->row($company, $schedule, $o));

        $insert(['employee_id' => $e1, 'effective_from' => '2026-01-01', 'effective_until' => '2026-01-31']);

        $this->assertRejected(fn () => $insert(['employee_id' => $e1, 'effective_from' => '2026-01-31', 'effective_until' => '2026-02-15'])); // hari terakhir sama
        $insert(['employee_id' => $e1, 'effective_from' => '2026-02-01', 'effective_until' => '2026-02-28']);                                // berurutan
        $insert(['employee_id' => $e1, 'effective_from' => '2026-03-01', 'effective_until' => null]);                                        // tanpa batas akhir
        $this->assertRejected(fn () => $insert(['employee_id' => $e1, 'effective_from' => '2026-03-15', 'effective_until' => '2026-03-20'])); // di dalam rentang terbuka
        $insert(['employee_id' => $e2, 'effective_from' => '2026-01-01', 'effective_until' => '2026-01-31']);                                // karyawan lain boleh

        $this->assertSame(4, DB::table('schedule_assignments')->count());
    }

    public function test_group_assignments_cannot_overlap(): void
    {
        $company = $this->createCompany('PT A');
        $schedule = $this->schedule($company);
        $g1 = $this->groupId($company, 'Gudang');
        $g2 = $this->groupId($company, 'Toko');
        $insert = fn (array $o) => DB::table('schedule_assignments')->insert($this->row($company, $schedule, $o));

        $insert(['group_id' => $g1, 'effective_from' => '2026-01-01', 'effective_until' => null]);

        $this->assertRejected(fn () => $insert(['group_id' => $g1, 'effective_from' => '2026-06-01', 'effective_until' => '2026-06-30']));
        $insert(['group_id' => $g2, 'effective_from' => '2026-01-01', 'effective_until' => null]);

        $this->assertSame(2, DB::table('schedule_assignments')->count());
    }

    public function test_assignment_needs_exactly_one_target_and_valid_dates(): void
    {
        $company = $this->createCompany('PT A');
        $schedule = $this->schedule($company);
        $employee = $this->employeeId($company, 'K001');
        $group = $this->groupId($company, 'Gudang');
        $insert = fn (array $o) => DB::table('schedule_assignments')->insert($this->row($company, $schedule, $o));

        $this->assertRejected(fn () => $insert([]));                                                                        // tanpa sasaran
        $this->assertRejected(fn () => $insert(['employee_id' => $employee, 'group_id' => $group]));                         // dua sasaran
        $this->assertRejected(fn () => $insert(['employee_id' => $employee, 'effective_from' => '2026-02-01', 'effective_until' => '2026-01-01']));

        $this->assertSame(0, DB::table('schedule_assignments')->count());
    }

    public function test_roster_allows_day_off_and_rejects_duplicate_day(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');
        $schedule = $this->schedule($company);
        $e1 = $this->employeeId($company, 'K001');
        $e2 = $this->employeeId($company, 'K002');
        $insert = fn (array $o) => DB::table('shift_rosters')->insert(array_merge([
            'company_id' => $company->id, 'employee_id' => $e1, 'schedule_id' => $schedule->id,
            'work_date' => '2026-03-01', 'created_by' => $owner->id,
        ], $o));

        $insert(['schedule_id' => null]);                       // libur
        $this->assertRejected(fn () => $insert([]));             // tanggal yang sama untuk karyawan yang sama
        $insert(['work_date' => '2026-03-02']);
        $insert(['employee_id' => $e2]);                         // karyawan lain, tanggal sama

        $this->assertSame(3, DB::table('shift_rosters')->count());
        $this->assertTrue(ShiftRoster::withoutGlobalScopes()->whereNull('schedule_id')->first()->isDayOff());
    }

    public function test_audit_delete_action_is_allowed(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');

        DB::table('audit_logs')->insert([
            'company_id' => $company->id, 'actor_user_id' => $owner->id,
            'entity_type' => 'Holiday', 'entity_id' => 1, 'action' => 'hapus',
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'hapus']);
    }

    public function test_schedule_tables_are_isolated_per_company(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createUser($companyA, UserRole::OWNER, 'owner@a.test');
        $ownerB = $this->createUser($companyB, UserRole::OWNER, 'owner@b.test');
        $scheduleA = $this->schedule($companyA, 'Shift A');
        $scheduleB = $this->schedule($companyB, 'Shift B');

        foreach ([[$companyA, $scheduleA, $ownerA, 'K001'], [$companyB, $scheduleB, $ownerB, 'K001']] as [$company, $schedule, $owner, $code]) {
            $employee = $this->employeeId($company, $code.$company->id);
            DB::table('shift_rosters')->insert([
                'company_id' => $company->id, 'employee_id' => $employee, 'schedule_id' => $schedule->id,
                'work_date' => '2026-03-01', 'created_by' => $owner->id,
            ]);
            DB::table('schedule_assignments')->insert($this->row($company, $schedule, ['employee_id' => $employee]));
            DB::table('employee_groups')->insert(['company_id' => $company->id, 'name' => 'Kelompok '.$company->id]);
            DB::table('holidays')->insert(['company_id' => $company->id, 'holiday_date' => '2026-08-17', 'name' => 'Libur '.$company->id]);
        }

        $this->actingAs($ownerA);

        $this->assertSame(1, ShiftRoster::count());
        $this->assertSame(1, ScheduleAssignment::count());
        $this->assertSame(1, EmployeeGroup::count());
        $this->assertSame(1, Holiday::count());
        $this->assertSame($companyA->id, ShiftRoster::first()->company_id);
        $this->assertSame($companyA->id, Holiday::first()->company_id);
    }
}
