<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class WorkScheduleEmployeeTest extends TestCase
{
    use CreatesTenants;
    use CreatesWorkSchedules;
    use RefreshDatabase;

    private Company $company;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
    }

    private function employee(string $code, bool $active = true): int
    {
        return $this->insertEmployee($this->company, $this->owner, $code, $active);
    }

    /** @return list<int> */
    private function members(int $scheduleId): array
    {
        return DB::table('employees')->where('work_schedule_id', $scheduleId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function add(int $scheduleId, array $ids)
    {
        return $this->actingAs($this->owner)->post(route('work-schedules.employees.store', $scheduleId), ['employee_ids' => $ids]);
    }

    public function test_owner_can_apply_a_schedule_to_employees_with_audit(): void
    {
        $schedule = $this->makeOffice($this->company, 'Office Hour');
        $a = $this->employee('K001');
        $b = $this->employee('K002');

        $this->add($schedule->id, [$a, $b])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', '2 karyawan memakai jam kerja Office Hour.');

        $this->assertSame([$a, $b], $this->members($schedule->id));
        $log = DB::table('audit_logs')->where('entity_type', 'WorkSchedule')->where('entity_id', $schedule->id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('added_employee_ids', $log->new_value);
    }

    public function test_employees_already_on_this_schedule_are_skipped(): void
    {
        $schedule = $this->makeOffice($this->company);
        $a = $this->employee('K001');
        $b = $this->employee('K002');

        $this->add($schedule->id, [$a])->assertSessionHasNoErrors();
        $this->add($schedule->id, [$a, $b])->assertSessionHas('success', fn (string $m) => str_contains($m, '1 karyawan'));

        $audits = DB::table('audit_logs')->where('entity_type', 'WorkSchedule')->where('entity_id', $schedule->id)->count();
        $this->add($schedule->id, [$a, $b])->assertSessionHas('success', fn (string $m) => str_contains($m, 'sudah memakai jam kerja ini'));

        $this->assertSame($audits, DB::table('audit_logs')->where('entity_type', 'WorkSchedule')->where('entity_id', $schedule->id)->count());
    }

    public function test_employee_on_another_schedule_is_rejected_and_nothing_changes(): void
    {
        $first = $this->makeOffice($this->company, 'Office Hour');
        $second = $this->makeShiftHours($this->company, 'Shift Pagi');
        $a = $this->employee('K001');
        $b = $this->employee('K002');
        $this->assignSchedule($a, $first);

        $this->add($second->id, [$a, $b])->assertSessionHasErrors('employee_ids');

        $this->assertSame([$a], $this->members($first->id));
        $this->assertSame([], $this->members($second->id));
    }

    public function test_invalid_employees_and_inactive_schedule_are_rejected(): void
    {
        $schedule = $this->makeOffice($this->company);
        $inactiveSchedule = $this->makeOffice($this->company, 'Nonaktif', active: false);
        $other = $this->createCompany('PT B');
        $foreign = $this->insertEmployee($other, $this->createOwner($other, 'owner@b.test'), 'K001', true);
        $inactive = $this->employee('K009', false);
        $mine = $this->employee('K001');

        $this->add($schedule->id, [])->assertSessionHasErrors('employee_ids');
        $this->add($schedule->id, [$mine, $mine])->assertSessionHasErrors('employee_ids.1');
        $this->add($schedule->id, ['abc'])->assertSessionHasErrors('employee_ids.0');
        $this->add($schedule->id, [$inactive])->assertSessionHasErrors('employee_ids');
        $this->add($schedule->id, [$foreign])->assertSessionHasErrors('employee_ids');
        $this->add($schedule->id, [999999])->assertSessionHasErrors('employee_ids');
        $this->add($schedule->id, [$mine, $foreign])->assertSessionHasErrors('employee_ids');
        $this->add($inactiveSchedule->id, [$mine])->assertSessionHasErrors('employee_ids');

        $this->assertSame([], $this->members($schedule->id));
        $this->assertSame([], $this->members($inactiveSchedule->id));
    }

    public function test_owner_can_remove_an_employee_with_audit(): void
    {
        $schedule = $this->makeOffice($this->company);
        $a = $this->employee('K001');
        $b = $this->employee('K002', false); // karyawan nonaktif tetap bisa dikeluarkan
        $this->assignSchedule($a, $schedule);
        $this->assignSchedule($b, $schedule);

        $this->actingAs($this->owner)->delete(route('work-schedules.employees.destroy', [$schedule->id, $b]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([$a], $this->members($schedule->id));
        $log = DB::table('audit_logs')->where('entity_type', 'WorkSchedule')->where('reason', 'Karyawan dikeluarkan dari jam kerja.')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('removed_employee_ids', $log->old_value);

        $this->actingAs($this->owner)->delete(route('work-schedules.employees.destroy', [$schedule->id, $b]))->assertSessionHasErrors('employee');
    }

    public function test_members_are_listed_with_search_and_pagination(): void
    {
        $schedule = $this->makeOffice($this->company);
        $other = $this->makeShiftHours($this->company);
        foreach (range(1, 12) as $i) {
            $this->assignSchedule($this->employee('K'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)), $schedule);
        }
        $this->assignSchedule($this->employee('K099'), $other);

        $url = route('work-schedules.employees.index', $schedule->id);

        $this->actingAs($this->owner)->getJson($url)->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('data.0.employee_code', 'K001')
            ->assertJsonMissingPath('data.0.company_id');

        $this->actingAs($this->owner)->getJson($url.'?page=2')->assertJsonCount(2, 'data');
        $this->actingAs($this->owner)->getJson($url.'?search=K005')->assertJsonCount(1, 'data');
    }

    public function test_candidates_are_active_employees_without_any_schedule(): void
    {
        $schedule = $this->makeOffice($this->company);
        $other = $this->makeShiftHours($this->company);
        $this->assignSchedule($this->employee('K001'), $schedule);
        $this->assignSchedule($this->employee('K002'), $other);
        $this->employee('K003');
        $this->employee('K004', false);

        $codes = collect($this->actingAs($this->owner)->getJson(route('work-schedules.employees.candidates', $schedule->id))->assertOk()->json('data'))->pluck('employee_code')->all();

        $this->assertSame(['K003'], $codes);
    }

    public function test_employee_role_guest_and_other_company_cannot_use_the_endpoints(): void
    {
        $schedule = $this->makeOffice($this->company);
        $a = $this->employee('K001');
        $this->assignSchedule($a, $schedule);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->getJson(route('work-schedules.employees.index', $schedule->id))->assertForbidden();
        $this->actingAs($user)->getJson(route('work-schedules.employees.candidates', $schedule->id))->assertForbidden();
        $this->actingAs($user)->post(route('work-schedules.employees.store', $schedule->id), ['employee_ids' => [$a]])->assertForbidden();
        $this->actingAs($user)->delete(route('work-schedules.employees.destroy', [$schedule->id, $a]))->assertForbidden();

        auth()->logout();
        $this->getJson(route('work-schedules.employees.index', $schedule->id))->assertUnauthorized();

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreign = $this->makeOffice($other, 'Milik B');

        $this->actingAs($otherOwner)->getJson(route('work-schedules.employees.index', $schedule->id))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('work-schedules.employees.index', $foreign->id))->assertNotFound();
        $this->add($foreign->id, [$a])->assertNotFound();

        $this->assertSame([$a], $this->members($schedule->id));
    }
}
