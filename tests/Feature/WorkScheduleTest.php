<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Models\EmployeeGroup;
use App\Models\ScheduleAssignment;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class WorkScheduleTest extends TestCase
{
    use CreatesTenants;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Shift 1',
            'shift_code' => 'S1',
            'clock_in_time' => '07:00',
            'clock_out_time' => '15:00',
            'break_start_time' => '12:00',
            'break_end_time' => '13:00',
            'late_tolerance_minutes' => 10,
            'clock_in_opens_minutes_before' => 60,
            'work_days' => [1, 2, 3, 4, 5],
            'is_default' => false,
        ], $override);
    }

    private function createSchedule(Company $company, string $name = 'Shift Lama', bool $default = false): WorkSchedule
    {
        $schedule = new WorkSchedule();
        $schedule->forceFill([
            'company_id' => $company->id,
            'name' => $name,
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '16:00:00',
            'crosses_midnight' => false,
            'is_default' => $default,
            'is_active' => true,
        ])->save();
        $schedule->syncWorkDays([1, 2, 3, 4, 5]);

        return $schedule;
    }

    public function test_owner_can_create_shift_with_days_and_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');

        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload())->assertRedirect();

        $this->assertDatabaseHas('work_schedules', [
            'company_id' => $company->id, 'name' => 'Shift 1', 'crosses_midnight' => false, 'is_active' => true,
        ]);
        $id = DB::table('work_schedules')->where('name', 'Shift 1')->value('id');
        $this->assertSame(7, DB::table('schedule_days')->where('schedule_id', $id)->count());
        $this->assertSame(5, DB::table('schedule_days')->where('schedule_id', $id)->where('is_work_day', true)->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'WorkSchedule', 'entity_id' => $id, 'action' => 'buat']);
    }

    public function test_crosses_midnight_is_computed_by_server(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');

        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload([
            'name' => 'Shift Malam', 'clock_in_time' => '22:00', 'clock_out_time' => '06:00',
            'break_start_time' => '00:30', 'break_end_time' => '01:00',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('work_schedules', ['name' => 'Shift Malam', 'crosses_midnight' => true]);

        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload([
            'name' => 'Shift 2', 'clock_in_time' => '15:00', 'clock_out_time' => '22:00',
            'break_start_time' => null, 'break_end_time' => null,
        ]))->assertRedirect();

        $this->assertDatabaseHas('work_schedules', ['name' => 'Shift 2', 'crosses_midnight' => false, 'break_start_time' => null]);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');
        $post = fn (array $override) => $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload($override));

        $post(['clock_out_time' => '07:00'])->assertSessionHasErrors('clock_out_time');
        $post(['break_start_time' => '16:00', 'break_end_time' => '17:00'])->assertSessionHasErrors('break_start_time');
        $post(['break_start_time' => '13:00', 'break_end_time' => '12:00'])->assertSessionHasErrors('break_start_time');
        $post(['break_end_time' => null])->assertSessionHasErrors('break_end_time');
        $post(['work_days' => []])->assertSessionHasErrors('work_days');
        $post(['work_days' => [1, 8]])->assertSessionHasErrors('work_days.1');
        $post(['late_tolerance_minutes' => 500])->assertSessionHasErrors('late_tolerance_minutes');
        $post(['clock_in_time' => '7 pagi'])->assertSessionHasErrors('clock_in_time');

        $this->assertDatabaseCount('work_schedules', 0);
    }

    public function test_company_id_and_crosses_midnight_from_input_are_ignored(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $owner = $this->createUser($companyA, UserRole::OWNER, 'owner@a.test');

        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload([
            'company_id' => $companyB->id, 'crosses_midnight' => true, 'is_active' => false,
        ]))->assertRedirect();

        $this->assertDatabaseHas('work_schedules', ['company_id' => $companyA->id, 'crosses_midnight' => false, 'is_active' => true]);
        $this->assertDatabaseMissing('work_schedules', ['company_id' => $companyB->id]);
    }

    public function test_name_must_be_unique_per_company_only(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createUser($companyA, UserRole::OWNER, 'owner@a.test');
        $ownerB = $this->createUser($companyB, UserRole::OWNER, 'owner@b.test');

        $this->actingAs($ownerA)->post(route('work-schedules.store'), $this->payload())->assertRedirect();
        $this->actingAs($ownerA)->post(route('work-schedules.store'), $this->payload())->assertSessionHasErrors('name');
        $this->actingAs($ownerB)->post(route('work-schedules.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertDatabaseCount('work_schedules', 2);
    }

    public function test_employee_cannot_access_shifts(): void
    {
        $company = $this->createCompany('PT A');
        $employee = $this->createUser($company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($employee)->get(route('work-schedules.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('work-schedules.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('work_schedules', 0);
    }

    public function test_owner_cannot_change_other_company_shift(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerB = $this->createUser($companyB, UserRole::OWNER, 'owner@b.test');
        $scheduleA = $this->createSchedule($companyA, 'Shift A');

        $this->actingAs($ownerB)->put(route('work-schedules.update', $scheduleA), $this->payload(['name' => 'Dibajak']))->assertNotFound();
        $this->actingAs($ownerB)->patch(route('work-schedules.status', $scheduleA), ['is_active' => false])->assertNotFound();

        $this->assertDatabaseHas('work_schedules', ['id' => $scheduleA->id, 'name' => 'Shift A', 'is_active' => true]);
    }

    public function test_only_one_default_per_company(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');

        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload(['name' => 'Shift A', 'is_default' => true]))->assertRedirect();
        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload(['name' => 'Shift B', 'is_default' => true]))->assertRedirect();

        $defaults = DB::table('work_schedules')->where('company_id', $company->id)->where('is_default', true)->pluck('name');
        $this->assertSame(['Shift B'], $defaults->all());
    }

    public function test_default_in_other_company_is_not_affected(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createUser($companyA, UserRole::OWNER, 'owner@a.test');
        $this->createSchedule($companyB, 'Shift B', default: true);

        $this->actingAs($ownerA)->post(route('work-schedules.store'), $this->payload(['is_default' => true]))->assertRedirect();

        $this->assertDatabaseHas('work_schedules', ['company_id' => $companyB->id, 'name' => 'Shift B', 'is_default' => true]);
    }

    public function test_inactive_shift_cannot_become_default(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');
        $schedule = $this->createSchedule($company);
        $this->actingAs($owner)->patch(route('work-schedules.status', $schedule), ['is_active' => false])->assertRedirect();

        $this->actingAs($owner)
            ->put(route('work-schedules.update', $schedule), $this->payload(['name' => 'Shift Lama', 'is_default' => true]))
            ->assertSessionHasErrors('is_default');

        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_default' => false]);
    }

    public function test_default_shift_cannot_be_deactivated(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');
        $schedule = $this->createSchedule($company, 'Shift Default', default: true);

        $this->actingAs($owner)->patch(route('work-schedules.status', $schedule), ['is_active' => false])
            ->assertSessionHasErrors('is_active');

        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_active' => true]);
    }

    public function test_owner_can_update_shift_and_changes_are_audited(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');
        $schedule = $this->createSchedule($company);

        $this->actingAs($owner)->put(route('work-schedules.update', $schedule), $this->payload([
            'name' => 'Shift Lama', 'work_days' => [1, 2, 3, 4, 5, 6], 'late_tolerance_minutes' => 15,
        ]))->assertRedirect();

        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'late_tolerance_minutes' => 15, 'clock_in_time' => '07:00:00']);
        $this->assertSame(6, DB::table('schedule_days')->where('schedule_id', $schedule->id)->where('is_work_day', true)->count());

        $log = DB::table('audit_logs')->where('entity_id', $schedule->id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('work_days', $log->new_value);
    }

    public function test_unchanged_update_does_not_write_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');
        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload())->assertRedirect();
        $schedule = WorkSchedule::where('name', 'Shift 1')->firstOrFail();

        // $this->actingAs($owner)->put(route('work-schedules.update', $schedule), $this->payload())->assertRedirect();

        $this->actingAs($owner)->put(route('work-schedules.update', $schedule), $this->payload(['is_default' => true]))->assertRedirect();
        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $schedule->id, 'action' => 'ubah']);
    }

    public function test_owner_can_deactivate_and_reactivate_shift(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createUser($company, UserRole::OWNER, 'owner@a.test');
        $schedule = $this->createSchedule($company);

        $this->actingAs($owner)->patch(route('work-schedules.status', $schedule), ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_active' => false]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $schedule->id, 'action' => 'nonaktifkan']);

        $this->actingAs($owner)->patch(route('work-schedules.status', $schedule), ['is_active' => true])->assertRedirect();
        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_active' => true]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $schedule->id, 'action' => 'aktifkan']);
    }

    public function test_index_lists_only_own_company_shifts_with_work_days(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createUser($companyA, UserRole::OWNER, 'owner@a.test');
        $this->createSchedule($companyA, 'Shift A');
        $this->createSchedule($companyB, 'Shift B');

        $this->actingAs($ownerA)->get(route('work-schedules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('work-schedules/index')
                ->has('schedules.data', 1)
                ->where('schedules.data.0.name', 'Shift A')
                ->where('schedules.data.0.clock_in_time', '08:00')
                ->where('schedules.data.0.work_days', [1, 2, 3, 4, 5]));
    }

        public function test_first_shift_automatically_becomes_default(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);

        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload(['name' => 'Shift 1', 'is_default' => false]))->assertRedirect();
        $this->assertDatabaseHas('work_schedules', ['name' => 'Shift 1', 'is_default' => true]);

        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload(['name' => 'Shift 2', 'is_default' => false]))->assertRedirect();
        $this->assertDatabaseHas('work_schedules', ['name' => 'Shift 2', 'is_default' => false]);
        $this->assertDatabaseHas('work_schedules', ['name' => 'Shift 1', 'is_default' => true]);
    }

    public function test_default_shift_cannot_be_turned_off_but_can_be_replaced(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload(['name' => 'Shift 1']))->assertRedirect();
        $this->actingAs($owner)->post(route('work-schedules.store'), $this->payload(['name' => 'Shift 2']))->assertRedirect();
        $shift1 = WorkSchedule::where('name', 'Shift 1')->firstOrFail();
        $shift2 = WorkSchedule::where('name', 'Shift 2')->firstOrFail();

        $this->actingAs($owner)->put(route('work-schedules.update', $shift1), $this->payload(['name' => 'Shift 1', 'is_default' => false]))
            ->assertSessionHasErrors('is_default');
        $this->assertDatabaseHas('work_schedules', ['id' => $shift1->id, 'is_default' => true]);

        $this->actingAs($owner)->put(route('work-schedules.update', $shift2), $this->payload(['name' => 'Shift 2', 'is_default' => true]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('work_schedules', ['id' => $shift2->id, 'is_default' => true]);
        $this->assertDatabaseHas('work_schedules', ['id' => $shift1->id, 'is_default' => false]);
    }

    public function test_shift_in_use_cannot_be_deactivated_but_ended_use_is_allowed(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $schedule = $this->createSchedule($company, 'Shift Dipakai');

        $group = new EmployeeGroup();
        $group->forceFill(['company_id' => $company->id, 'name' => 'Gudang'])->save();

        $assignment = new ScheduleAssignment();
        $assignment->forceFill([
            'company_id' => $company->id, 'schedule_id' => $schedule->id, 'group_id' => $group->id,
            'effective_from' => '2020-01-01', 'effective_until' => null,
        ])->save();

        $this->actingAs($owner)->patch(route('work-schedules.status', $schedule), ['is_active' => false])
            ->assertSessionHasErrors('is_active');
        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_active' => true]);

        // Penerapan sudah berakhir di masa lalu: shift boleh dinonaktifkan
        $assignment->forceFill(['effective_until' => '2020-12-31'])->save();

        $this->actingAs($owner)->patch(route('work-schedules.status', $schedule), ['is_active' => false])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_active' => false]);
    }

    public function test_shift_in_future_roster_cannot_be_deactivated(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $schedule = $this->createSchedule($company, 'Shift Roster');
        $account = $this->createUser($company, UserRole::EMPLOYEE, 'k1@x.test');

        $employeeId = DB::table('employees')->insertGetId([
            'company_id' => $company->id, 'user_id' => $account->id, 'employee_code' => 'K001',
            'full_name' => 'Karyawan Uji', 'category' => 'staf_kantor', 'start_date' => '2020-01-01', 'status' => 'nonaktif',
        ]);
        DB::table('shift_rosters')->insert([
            'company_id' => $company->id, 'employee_id' => $employeeId, 'schedule_id' => $schedule->id,
            'work_date' => now('Asia/Jakarta')->addDays(3)->toDateString(), 'created_by' => $owner->id,
        ]);

        $this->actingAs($owner)->patch(route('work-schedules.status', $schedule), ['is_active' => false])
            ->assertSessionHasErrors('is_active');
        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_active' => true]);
    }
}
