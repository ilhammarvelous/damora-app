<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\ScheduleAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchedules;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ScheduleAssignmentTest extends TestCase
{
    use CreatesSchedules;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->mockAttendanceLock(false);
    }

    /** @return array<string, mixed> */
    private function payload(int $targetId, int $scheduleId, array $override = []): array
    {
        return array_merge([
            'target_type' => 'employee',
            'target_id' => $targetId,
            'schedule_id' => $scheduleId,
            'effective_from' => '2026-03-01',
            'effective_until' => null,
        ], $override);
    }

    private function store(array $payload)
    {
        return $this->actingAs($this->owner)->post(route('schedule-assignments.store'), $payload);
    }

    private function employeeId(string $code = 'K001'): int
    {
        return $this->insertEmployee($this->company, $this->owner, $code, active: true);
    }

    public function test_owner_can_assign_shift_to_employee_with_audit(): void
    {
        $employee = $this->employeeId();
        $shift = $this->makeShift($this->company, 'Shift 1');

        $this->store($this->payload($employee, $shift->id))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('schedule_assignments', [
            'company_id' => $this->company->id, 'schedule_id' => $shift->id, 'employee_id' => $employee,
            'group_id' => null, 'effective_from' => '2026-03-01', 'effective_until' => null,
        ]);
        $id = DB::table('schedule_assignments')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'ScheduleAssignment', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_owner_can_assign_shift_to_group(): void
    {
        $group = $this->makeGroup($this->company);
        $shift = $this->makeShift($this->company, 'Shift 1');

        $this->store($this->payload($group->id, $shift->id, ['target_type' => 'group', 'effective_until' => '2026-03-31']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('schedule_assignments', [
            'group_id' => $group->id, 'employee_id' => null, 'effective_from' => '2026-03-01', 'effective_until' => '2026-03-31',
        ]);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');
        $employee = $this->employeeId();
        $shift = $this->makeShift($this->company, 'Shift 1');

        $this->store($this->payload($employee, $shift->id, ['company_id' => $other->id]))->assertRedirect();

        $this->assertDatabaseHas('schedule_assignments', ['company_id' => $this->company->id]);
        $this->assertDatabaseMissing('schedule_assignments', ['company_id' => $other->id]);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $employee = $this->employeeId();
        $shift = $this->makeShift($this->company, 'Shift 1');

        $this->store($this->payload($employee, $shift->id, ['target_type' => 'tim']))->assertSessionHasErrors('target_type');
        $this->store($this->payload($employee, $shift->id, ['target_id' => null]))->assertSessionHasErrors('target_id');
        $this->store($this->payload($employee, $shift->id, ['schedule_id' => null]))->assertSessionHasErrors('schedule_id');
        $this->store($this->payload($employee, $shift->id, ['effective_from' => '01/03/2026']))->assertSessionHasErrors('effective_from');
        $this->store($this->payload($employee, $shift->id, ['effective_until' => '2026-02-01']))->assertSessionHasErrors('effective_until');
        $this->store($this->payload($employee, $shift->id, ['effective_from' => '1999-01-01']))->assertSessionHasErrors('effective_from');

        $this->assertDatabaseCount('schedule_assignments', 0);
    }

    public function test_target_and_schedule_from_other_company_are_rejected(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $otherEmployee = $this->insertEmployee($other, $otherOwner, 'K001', active: true);
        $otherGroup = $this->makeGroup($other, 'Milik B');
        $otherShift = $this->makeShift($other, 'Shift B');
        $mine = $this->employeeId();
        $myShift = $this->makeShift($this->company, 'Shift A');

        $this->store($this->payload($otherEmployee, $myShift->id))->assertSessionHasErrors('target_id');
        $this->store($this->payload($otherGroup->id, $myShift->id, ['target_type' => 'group']))->assertSessionHasErrors('target_id');
        $this->store($this->payload($mine, $otherShift->id))->assertSessionHasErrors('schedule_id');

        $this->assertDatabaseCount('schedule_assignments', 0);
    }

    public function test_inactive_schedule_and_inactive_employee_are_rejected(): void
    {
        $inactiveEmployee = $this->insertEmployee($this->company, $this->owner, 'K009', active: false);
        $active = $this->employeeId();
        $inactiveShift = $this->makeShift($this->company, 'Nonaktif', active: false);
        $shift = $this->makeShift($this->company, 'Aktif');

        $this->store($this->payload($active, $inactiveShift->id))->assertSessionHasErrors('schedule_id');
        $this->store($this->payload($inactiveEmployee, $shift->id))->assertSessionHasErrors('target_id');

        $this->assertDatabaseCount('schedule_assignments', 0);
    }

    public function test_new_open_ended_assignment_closes_the_previous_one(): void
    {
        $employee = $this->employeeId();
        $shiftA = $this->makeShift($this->company, 'A');
        $shiftB = $this->makeShift($this->company, 'B');
        $old = $this->makeAssignment($this->company, $shiftA, $employee, null, '2026-01-01');

        $this->store($this->payload($employee, $shiftB->id, ['effective_from' => '2026-03-01']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('schedule_assignments', ['id' => $old->id, 'effective_until' => '2026-02-28']);
        $this->assertDatabaseHas('schedule_assignments', ['schedule_id' => $shiftB->id, 'effective_from' => '2026-03-01', 'effective_until' => null]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'ScheduleAssignment', 'entity_id' => $old->id, 'action' => 'ubah']);
    }

    public function test_overlapping_closed_range_is_rejected_without_changing_anything(): void
    {
        $employee = $this->employeeId();
        $shiftA = $this->makeShift($this->company, 'A');
        $shiftB = $this->makeShift($this->company, 'B');
        $old = $this->makeAssignment($this->company, $shiftA, $employee, null, '2026-01-01');

        $this->store($this->payload($employee, $shiftB->id, ['effective_from' => '2026-03-01', 'effective_until' => '2026-03-15']))
            ->assertSessionHasErrors('effective_from');

        $this->assertDatabaseHas('schedule_assignments', ['id' => $old->id, 'effective_until' => null]);
        $this->assertDatabaseCount('schedule_assignments', 1);
    }

    public function test_open_ended_assignment_is_rejected_when_it_would_cross_a_future_one(): void
    {
        $employee = $this->employeeId();
        $shiftA = $this->makeShift($this->company, 'A');
        $shiftB = $this->makeShift($this->company, 'B');
        $shiftC = $this->makeShift($this->company, 'C');
        $first = $this->makeAssignment($this->company, $shiftA, $employee, null, '2026-01-01', '2026-05-31');
        $this->makeAssignment($this->company, $shiftB, $employee, null, '2026-06-01');

        $this->store($this->payload($employee, $shiftC->id, ['effective_from' => '2026-03-01']))
            ->assertSessionHasErrors('effective_from');

        // Tidak ada penerapan yang ikut tertutup
        $this->assertDatabaseHas('schedule_assignments', ['id' => $first->id, 'effective_until' => '2026-05-31']);
        $this->assertDatabaseCount('schedule_assignments', 2);
    }

    public function test_adjacent_ranges_are_accepted(): void
    {
        $employee = $this->employeeId();
        $shiftA = $this->makeShift($this->company, 'A');
        $shiftB = $this->makeShift($this->company, 'B');
        $this->makeAssignment($this->company, $shiftA, $employee, null, '2026-01-01', '2026-01-31');

        $this->store($this->payload($employee, $shiftB->id, ['effective_from' => '2026-02-01', 'effective_until' => '2026-02-28']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('schedule_assignments', 2);
    }

    public function test_attendance_lock_blocks_create_end_and_delete(): void
    {
        $employee = $this->employeeId();
        $shiftA = $this->makeShift($this->company, 'A');
        $shiftB = $this->makeShift($this->company, 'B');
        $existing = $this->makeAssignment($this->company, $shiftA, $employee, null, '2026-01-01');

        $this->mockAttendanceLock(true);

        $this->store($this->payload($employee, $shiftB->id, ['effective_from' => '2026-03-01']))->assertSessionHasErrors('effective_from');
        $this->actingAs($this->owner)->patch(route('schedule-assignments.end', $existing), ['effective_until' => '2026-03-31'])->assertSessionHasErrors('effective_until');
        $this->actingAs($this->owner)->delete(route('schedule-assignments.destroy', $existing))->assertSessionHasErrors('assignment');

        $this->assertDatabaseHas('schedule_assignments', ['id' => $existing->id, 'effective_until' => null]);
        $this->assertDatabaseCount('schedule_assignments', 1);
    }

    public function test_owner_can_end_assignment_but_not_extend_it(): void
    {
        $employee = $this->employeeId();
        $shift = $this->makeShift($this->company, 'A');
        $assignment = $this->makeAssignment($this->company, $shift, $employee, null, '2026-01-01');
        $end = fn (string $date) => $this->actingAs($this->owner)->patch(route('schedule-assignments.end', $assignment), ['effective_until' => $date]);

        $end('2026-06-30')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('schedule_assignments', ['id' => $assignment->id, 'effective_until' => '2026-06-30']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $assignment->id, 'action' => 'ubah']);

        $end('2026-12-31')->assertSessionHasErrors('effective_until'); // diperpanjang
        $end('2025-12-31')->assertSessionHasErrors('effective_until'); // sebelum tanggal mulai
        $this->assertDatabaseHas('schedule_assignments', ['id' => $assignment->id, 'effective_until' => '2026-06-30']);

        $auditCount = DB::table('audit_logs')->where('entity_id', $assignment->id)->count();
        $end('2026-06-30')->assertRedirect()->assertSessionHasNoErrors(); // tanggal sama: tidak ada perubahan
        $this->assertSame($auditCount, DB::table('audit_logs')->where('entity_id', $assignment->id)->count());
    }

    public function test_owner_can_delete_assignment_with_audit(): void
    {
        $employee = $this->employeeId();
        $shift = $this->makeShift($this->company, 'A');
        $assignment = $this->makeAssignment($this->company, $shift, $employee, null, '2026-03-01');

        $this->actingAs($this->owner)->delete(route('schedule-assignments.destroy', $assignment))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('schedule_assignments', ['id' => $assignment->id]);
        $log = DB::table('audit_logs')->where('entity_type', 'ScheduleAssignment')->where('entity_id', $assignment->id)->where('action', 'hapus')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('2026-03-01', $log->old_value);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $employeeUser = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');
        $employee = $this->employeeId();
        $shift = $this->makeShift($this->company, 'A');
        $assignment = $this->makeAssignment($this->company, $shift, $employee, null, '2026-03-01');

        $this->actingAs($employeeUser)->get(route('schedule-assignments.index'))->assertForbidden();
        $this->actingAs($employeeUser)->post(route('schedule-assignments.store'), $this->payload($employee, $shift->id, ['effective_from' => '2026-05-01']))->assertForbidden();
        $this->actingAs($employeeUser)->patch(route('schedule-assignments.end', $assignment), ['effective_until' => '2026-03-31'])->assertForbidden();
        $this->actingAs($employeeUser)->delete(route('schedule-assignments.destroy', $assignment))->assertForbidden();
        $this->assertDatabaseCount('schedule_assignments', 1);

        auth()->logout();
        $this->get(route('schedule-assignments.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_assignment(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $otherEmployee = $this->insertEmployee($other, $otherOwner, 'K001', active: true);
        $otherShift = $this->makeShift($other, 'Shift B');
        $assignment = $this->makeAssignment($other, $otherShift, $otherEmployee, null, '2026-03-01');

        $this->actingAs($this->owner)->patch(route('schedule-assignments.end', $assignment), ['effective_until' => '2026-03-31'])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('schedule-assignments.destroy', $assignment))->assertNotFound();

        $this->assertDatabaseHas('schedule_assignments', ['id' => $assignment->id, 'effective_until' => null]);
    }

    public function test_index_lists_own_company_with_phase_filters_and_options(): void
    {
        $today = now('Asia/Jakarta');
        $shift = $this->makeShift($this->company, 'Shift 1', default: true);
        $e1 = $this->employeeId('K001');
        $e2 = $this->employeeId('K002');
        $e3 = $this->employeeId('K003');

        $this->makeAssignment($this->company, $shift, $e1, null, $today->copy()->subDays(60)->toDateString(), $today->copy()->subDays(30)->toDateString());
        $this->makeAssignment($this->company, $shift, $e2, null, $today->copy()->subDays(10)->toDateString());
        $this->makeAssignment($this->company, $shift, $e3, null, $today->copy()->addDays(10)->toDateString());

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->makeAssignment($other, $this->makeShift($other, 'Shift B'), $this->insertEmployee($other, $otherOwner, 'K001', active: true), null, '2026-01-01');

        $this->actingAs($this->owner)->get(route('schedule-assignments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('schedule-assignments/index', false)
                ->has('assignments.data', 3)
                ->where('assignments.data.0.phase', 'akan_datang')
                ->where('assignments.data.1.phase', 'berlaku')
                ->where('assignments.data.2.phase', 'berakhir')
                ->where('assignments.data.2.can_end', false)
                ->where('assignments.data.1.target_type', 'employee')
                ->where('assignments.data.1.target_name', 'Karyawan K002')
                ->where('assignments.data.1.schedule_name', 'Shift 1')
                ->missing('assignments.data.0.company_id')
                ->has('employeeOptions', 3)
                ->has('scheduleOptions', 1)
                ->where('defaults.today', $today->toDateString())
                ->where('hasDefault', true));

        foreach (['berlaku' => 'berlaku', 'akan_datang' => 'akan_datang', 'berakhir' => 'berakhir'] as $filter => $phase) {
            $this->actingAs($this->owner)->get(route('schedule-assignments.index', ['status' => $filter]))
                ->assertInertia(fn (Assert $page) => $page->component('schedule-assignments/index', false)->has('assignments.data', 1)->where('assignments.data.0.phase', $phase));
        }

        $this->actingAs($this->owner)->get(route('schedule-assignments.index', ['target' => 'group']))
            ->assertInertia(fn (Assert $page) => $page->component('schedule-assignments/index', false)->has('assignments.data', 0));

        $this->actingAs($this->owner)->get(route('schedule-assignments.index', ['search' => 'K002']))
            ->assertInertia(fn (Assert $page) => $page->component('schedule-assignments/index', false)->has('assignments.data', 1)->where('assignments.data.0.target_code', 'K002'));
    }
}
