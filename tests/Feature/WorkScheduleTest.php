<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class WorkScheduleTest extends TestCase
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

    /** @return array<string, mixed> sama dengan makeOffice() bawaan */
    private function officePayload(array $override = [], array $activeDays = [1, 2, 3, 4, 5, 6]): array
    {
        return array_merge([
            'name' => 'Office Hour',
            'type' => 'office',
            'days' => collect(range(1, 7))->map(fn (int $day) => [
                'day_of_week' => $day, 'is_active' => in_array($day, $activeDays, true),
                'check_in_open_minutes' => 30, 'start_time' => '08:00', 'late_tolerance_minutes' => 5,
                'end_time' => '17:00', 'break_start_time' => '12:00', 'break_end_time' => '13:00',
            ])->all(),
        ], $override);
    }

    /** @return array<string, mixed> */
    private function shiftPayload(array $override = []): array
    {
        return array_merge([
            'name' => 'Shift Pagi', 'type' => 'shift', 'check_in_open_minutes' => 30, 'start_time' => '08:00',
            'late_tolerance_minutes' => 5, 'end_time' => '16:00', 'break_start_time' => '12:00', 'break_end_time' => '13:00',
        ], $override);
    }

    private function store(array $body)
    {
        return $this->actingAs($this->owner)->post(route('work-schedules.store'), $body);
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function days(int $scheduleId)
    {
        return DB::table('work_schedule_days')->where('work_schedule_id', $scheduleId)->orderBy('day_of_week')->get();
    }

    public function test_owner_can_create_an_office_schedule_with_computed_totals_and_audit(): void
    {
        $this->store($this->officePayload())->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Jam kerja berhasil ditambahkan.');

        $schedule = DB::table('work_schedules')->first();
        $this->assertSame($this->company->id, $schedule->company_id);
        $this->assertSame('office', $schedule->type);
        $this->assertTrue((bool) $schedule->is_active);

        $days = $this->days($schedule->id);
        $this->assertCount(7, $days);
        $this->assertSame(6, $days->where('is_active', true)->count());
        $this->assertFalse((bool) $days->last()->is_active); // Minggu
        $this->assertSame(480, (int) $days->first()->work_minutes); // 08:00-17:00 dikurangi istirahat satu jam
        $this->assertFalse((bool) $days->first()->crosses_midnight);
        $this->assertSame('office', $days->first()->schedule_type);

        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'WorkSchedule', 'entity_id' => $schedule->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_owner_can_create_shift_schedules_including_one_crossing_midnight(): void
    {
        $this->store($this->shiftPayload(['name' => 'Malam', 'start_time' => '22:00', 'end_time' => '06:00', 'break_start_time' => '01:00', 'break_end_time' => '02:00']))
            ->assertSessionHasNoErrors();
        $this->store($this->shiftPayload(['name' => 'Pagi', 'break_start_time' => null, 'break_end_time' => null]))->assertSessionHasNoErrors();

        $night = DB::table('work_schedules')->where('name', 'Malam')->first();
        $row = $this->days($night->id)->sole();
        $this->assertSame('shift', $night->type);
        $this->assertSame(0, (int) $row->day_of_week);
        $this->assertTrue((bool) $row->crosses_midnight);
        $this->assertSame(420, (int) $row->work_minutes);

        $morning = $this->days(DB::table('work_schedules')->where('name', 'Pagi')->value('id'))->sole();
        $this->assertSame(480, (int) $morning->work_minutes);
        $this->assertNull($morning->break_start_time);
        $this->assertNull($morning->break_end_time);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->store($this->officePayload(['name' => '']))->assertSessionHasErrors('name');
        $this->store($this->officePayload(['name' => str_repeat('a', 101)]))->assertSessionHasErrors('name');
        $this->store($this->officePayload(['type' => null]))->assertSessionHasErrors('type');
        $this->store($this->officePayload(['type' => 'bebas']))->assertSessionHasErrors('type');

        // Office
        $this->store(array_diff_key($this->officePayload(), ['days' => 1]))->assertSessionHasErrors('days');
        $this->store($this->officePayload(['days' => array_slice($this->officePayload()['days'], 0, 6)]))->assertSessionHasErrors('days');
        $this->store($this->officePayload(activeDays: []))->assertSessionHasErrors('days');

        $duplicate = $this->officePayload();
        $duplicate['days'][1]['day_of_week'] = 1;
        $this->store($duplicate)->assertSessionHasErrors('days.1.day_of_week');

        $bad = function (array $dayOverride, string $key) {
            $payload = $this->officePayload();
            $payload['days'][0] = array_merge($payload['days'][0], $dayOverride);
            $this->store($payload)->assertSessionHasErrors($key);
        };
        $bad(['start_time' => '8am'], 'days.0.start_time');
        $bad(['check_in_open_minutes' => 241], 'days.0.check_in_open_minutes');
        $bad(['late_tolerance_minutes' => 121], 'days.0.late_tolerance_minutes');
        $bad(['end_time' => '08:00'], 'days.0.end_time');                                      // selesai sama dengan mulai
        $bad(['break_end_time' => null], 'days.0.break_end_time');                             // istirahat setengah terisi
        $bad(['break_start_time' => '18:00', 'break_end_time' => '19:00'], 'days.0.break_end_time'); // istirahat di luar jam kerja

        // Shift
        $this->store($this->shiftPayload(['end_time' => '08:00']))->assertSessionHasErrors('end_time');
        $this->store($this->shiftPayload(['check_in_open_minutes' => 999]))->assertSessionHasErrors('check_in_open_minutes');
        $this->store($this->shiftPayload(['break_start_time' => '17:00', 'break_end_time' => '18:00']))->assertSessionHasErrors('break_end_time');
        $this->store($this->shiftPayload(['end_time' => '09:00', 'break_start_time' => '08:00', 'break_end_time' => '09:00']))->assertSessionHasErrors('break_end_time'); // istirahat menghabiskan seluruh jam kerja

        $this->assertDatabaseCount('work_schedules', 0);
        $this->assertDatabaseCount('work_schedule_days', 0);
    }

    public function test_name_is_unique_per_company_ignoring_case(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->makeOffice($this->company, 'Office Hour');

        $this->store($this->shiftPayload(['name' => 'office hour']))->assertSessionHasErrors('name');
        $this->actingAs($otherOwner)->post(route('work-schedules.store'), $this->shiftPayload(['name' => 'Office Hour']))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('work_schedules', 2);
    }

    public function test_company_and_active_flag_from_input_are_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->store($this->shiftPayload(['company_id' => $other->id, 'is_active' => false]))->assertRedirect();

        $this->assertDatabaseHas('work_schedules', ['name' => 'Shift Pagi', 'company_id' => $this->company->id, 'is_active' => true]);
        $this->assertDatabaseMissing('work_schedules', ['company_id' => $other->id]);
    }

    public function test_update_replaces_days_keeps_the_type_and_audits_only_real_changes(): void
    {
        $schedule = $this->makeOffice($this->company);
        $url = route('work-schedules.update', $schedule->id);

        // Tanpa perubahan: tidak ada audit
        $this->actingAs($this->owner)->put($url, $this->officePayload())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'WorkSchedule', 'entity_id' => $schedule->id, 'action' => 'ubah']);

        $payload = $this->officePayload(['name' => 'Office Baru', 'type' => 'shift']); // tipe dari input diabaikan
        $payload['days'][0]['start_time'] = '09:00';
        $payload['days'][6]['is_active'] = true;
        $this->actingAs($this->owner)->put($url, $payload)->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Jam kerja berhasil diperbarui.');

        $row = DB::table('work_schedules')->where('id', $schedule->id)->first();
        $this->assertSame('Office Baru', $row->name);
        $this->assertSame('office', $row->type);

        $days = $this->days($schedule->id);
        $this->assertCount(7, $days);
        $this->assertSame('09:00', substr((string) $days->first()->start_time, 0, 5));
        $this->assertSame(420, (int) $days->first()->work_minutes);
        $this->assertTrue((bool) $days->last()->is_active);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'WorkSchedule', 'entity_id' => $schedule->id, 'action' => 'ubah']);
    }

    public function test_shift_hours_can_be_updated(): void
    {
        $schedule = $this->makeShiftHours($this->company, 'Shift Pagi');

        $this->actingAs($this->owner)->put(route('work-schedules.update', $schedule->id), $this->shiftPayload(['end_time' => '17:00']))->assertSessionHasNoErrors();

        $row = $this->days($schedule->id)->sole();
        $this->assertSame('17:00', substr((string) $row->end_time, 0, 5));
        $this->assertSame(480, (int) $row->work_minutes);
    }

    public function test_unused_schedule_can_be_deleted_with_its_days_and_is_audited(): void
    {
        $schedule = $this->makeOffice($this->company);

        $this->actingAs($this->owner)->delete(route('work-schedules.destroy', $schedule->id))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('work_schedules', ['id' => $schedule->id]);
        $this->assertSame(0, DB::table('work_schedule_days')->where('work_schedule_id', $schedule->id)->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'WorkSchedule', 'entity_id' => $schedule->id, 'action' => 'hapus']);
    }

    public function test_schedule_used_by_employees_or_shifts_cannot_be_deleted(): void
    {
        $office = $this->makeOffice($this->company);
        $shift = $this->makeShiftHours($this->company);
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->assignSchedule($employee, $office);
        $this->insertEmployeeShift($this->company, $employee, '2026-03-02', $shift->id, $this->owner->id);

        $this->actingAs($this->owner)->delete(route('work-schedules.destroy', $office->id))->assertSessionHasErrors('work_schedule');
        $this->actingAs($this->owner)->delete(route('work-schedules.destroy', $shift->id))->assertSessionHasErrors('work_schedule');

        $this->assertDatabaseHas('work_schedules', ['id' => $office->id]);
        $this->assertDatabaseHas('work_schedules', ['id' => $shift->id]);
        $this->assertSame(7, $this->days($office->id)->count());
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $schedule = $this->makeOffice($this->company);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('work-schedules.index'))->assertForbidden();
        $this->actingAs($user)->post(route('work-schedules.store'), $this->shiftPayload())->assertForbidden();
        $this->actingAs($user)->put(route('work-schedules.update', $schedule->id), $this->officePayload())->assertForbidden();
        $this->actingAs($user)->delete(route('work-schedules.destroy', $schedule->id))->assertForbidden();
        $this->assertDatabaseCount('work_schedules', 1);

        auth()->logout();
        $this->get(route('work-schedules.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_schedule(): void
    {
        $other = $this->createCompany('PT B');
        $schedule = $this->makeOffice($other, 'Milik B');

        $this->actingAs($this->owner)->put(route('work-schedules.update', $schedule->id), $this->officePayload(['name' => 'Dibajak']))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('work-schedules.destroy', $schedule->id))->assertNotFound();

        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'name' => 'Milik B']);
    }

    public function test_index_shows_totals_counts_delete_state_and_search(): void
    {
        $office = $this->makeOffice($this->company, 'Office Hour');
        $this->makeShiftHours($this->company, 'Shift Pagi');
        $this->makeOffice($this->createCompany('PT B'), 'Milik B');
        $this->assignSchedule($this->insertEmployee($this->company, $this->owner, 'K001', true), $office);

        $this->actingAs($this->owner)->get(route('work-schedules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('work-schedules/index', false)
                ->has('workSchedules.data', 2)
                ->where('workSchedules.data.0.name', 'Office Hour')
                ->where('workSchedules.data.0.type', 'office')
                ->where('workSchedules.data.0.total_label', '48 Jam')
                ->where('workSchedules.data.0.total_unit', 'per minggu')
                ->where('workSchedules.data.0.employees_count', 1)
                ->where('workSchedules.data.0.can_delete', false)
                ->has('workSchedules.data.0.days', 7)
                ->where('workSchedules.data.1.name', 'Shift Pagi')
                ->where('workSchedules.data.1.total_label', '7 Jam')
                ->where('workSchedules.data.1.total_unit', 'per hari')
                ->where('workSchedules.data.1.can_delete', true)
                ->has('workSchedules.data.1.days', 1)
                ->where('defaults.start_time', '08:00')
                ->missing('workSchedules.data.0.company_id'));

        $found = $this->actingAs($this->owner)->get(route('work-schedules.index', ['search' => 'shift']))->viewData('page')['props']['workSchedules']['data'];
        $this->assertCount(1, $found);
    }
}
