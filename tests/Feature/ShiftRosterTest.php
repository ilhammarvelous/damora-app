<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\ShiftRoster;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchedules;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

// Kalender uji: 1 Maret 2026 hari Minggu, 2 Maret Senin, 4 Maret Rabu
class ShiftRosterTest extends TestCase
{
    use CreatesSchedules;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;
    private WorkSchedule $default;
    private int $e1;
    private int $e2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->default = $this->makeShift($this->company, 'Default', default: true);
        $this->e1 = $this->insertEmployee($this->company, $this->owner, 'K001', active: true);
        $this->e2 = $this->insertEmployee($this->company, $this->owner, 'K002', active: true);
        $this->mockAttendanceLock(false);
    }

    /** @return array<string, mixed> */
    private function entry(int $employeeId, string $date, string $mode, ?int $scheduleId = null): array
    {
        return ['employee_id' => $employeeId, 'work_date' => $date, 'mode' => $mode, 'schedule_id' => $scheduleId];
    }

    private function save(array $entries)
    {
        return $this->actingAs($this->owner)->put(route('rosters.update'), ['entries' => $entries]);
    }

    private function rosterRows(): array
    {
        return DB::table('shift_rosters')->orderBy('employee_id')->orderBy('work_date')->get()
            ->map(fn ($row) => [(int) $row->employee_id, substr((string) $row->work_date, 0, 10), $row->schedule_id === null ? null : (int) $row->schedule_id])
            ->all();
    }

    private function seedRoster(int $employeeId, string $date, ?int $scheduleId): void
    {
        $roster = new ShiftRoster();
        $roster->forceFill([
            'company_id' => $this->company->id, 'employee_id' => $employeeId,
            'work_date' => $date, 'schedule_id' => $scheduleId, 'created_by' => $this->owner->id,
        ])->save();
    }

    public function test_index_shows_month_days_and_resolved_cells(): void
    {
        $special = $this->makeShift($this->company, 'Khusus');
        $this->makeHoliday($this->company, '2026-03-03', 'Libur Uji');
        $this->seedRoster($this->e1, '2026-03-04', $special->id);
        $this->insertEmployee($this->company, $this->owner, 'K003', active: false);

        $this->actingAs($this->owner)->get(route('rosters.index', ['month' => '2026-03']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('rosters/index', false)
                ->where('month', '2026-03')
                ->has('days', 31)
                ->where('days.0.date', '2026-03-01')
                ->where('days.0.weekday', 7)
                ->where('days.1.weekday', 1)
                ->where('days.2.holiday', 'Libur Uji')
                ->has('rows.data', 2) // karyawan nonaktif tidak tampil
                ->where('rows.data.0.employee_code', 'K001')
                ->where('rows.data.0.cells.2026-03-02.status', 'shift')
                ->where('rows.data.0.cells.2026-03-02.source', 'default')
                ->where('rows.data.0.cells.2026-03-02.schedule_id', $this->default->id)
                ->where('rows.data.0.cells.2026-03-01.status', 'day_off')
                ->where('rows.data.0.cells.2026-03-01.reason', 'non_work_day')
                ->where('rows.data.0.cells.2026-03-03.reason', 'holiday')
                ->where('rows.data.0.cells.2026-03-04.source', 'roster')
                ->where('rows.data.0.cells.2026-03-04.schedule_id', $special->id)
                ->where('rows.data.1.cells.2026-03-04.source', 'default')
                ->where('rows.data.0.cells.2026-03-02.editable', true)
                ->has('schedules', 2)
                ->has('categories', 2)
                ->missing('rows.data.0.company_id')
                ->missing('rows.data.0.face_embedding'));
    }

    public function test_index_marks_locked_and_unemployed_cells_as_not_editable(): void
    {
        $this->mockAttendanceLock(false, ["{$this->e1}|2026-03-02" => true]);
        DB::table('employees')->where('id', $this->e2)->update(['start_date' => '2026-03-10']);

        $this->actingAs($this->owner)->get(route('rosters.index', ['month' => '2026-03']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('rosters/index', false)
                ->where('rows.data.0.cells.2026-03-02.locked', true)
                ->where('rows.data.0.cells.2026-03-02.editable', false)
                ->where('rows.data.0.cells.2026-03-03.editable', true)
                ->where('rows.data.1.cells.2026-03-09.status', 'none')
                ->where('rows.data.1.cells.2026-03-09.reason', 'not_employed')
                ->where('rows.data.1.cells.2026-03-09.editable', false)
                ->where('rows.data.1.cells.2026-03-10.editable', true));
    }

    public function test_index_search_category_and_invalid_month(): void
    {
        $this->actingAs($this->owner)->get(route('rosters.index', ['month' => '2026-03', 'search' => 'K002']))
            ->assertInertia(fn (Assert $page) => $page->component('rosters/index', false)->has('rows.data', 1)->where('rows.data.0.employee_code', 'K002'));

        $this->actingAs($this->owner)->get(route('rosters.index', ['month' => '2026-03', 'category' => 'sales_lapangan']))
            ->assertInertia(fn (Assert $page) => $page->component('rosters/index', false)->has('rows.data', 0));

        $this->actingAs($this->owner)->get(route('rosters.index', ['month' => 'abc']))
            ->assertInertia(fn (Assert $page) => $page->component('rosters/index', false)->where('month', now('Asia/Jakarta')->format('Y-m')));
    }

    public function test_owner_can_set_shift_day_off_and_audit_is_one_summary(): void
    {
        $special = $this->makeShift($this->company, 'Khusus');

        $this->save([
            $this->entry($this->e1, '2026-03-04', 'shift', $special->id),
            $this->entry($this->e1, '2026-03-05', 'off'),
            $this->entry($this->e2, '2026-03-04', 'shift', $special->id),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([
            [$this->e1, '2026-03-04', $special->id],
            [$this->e1, '2026-03-05', null],
            [$this->e2, '2026-03-04', $special->id],
        ], $this->rosterRows());
        $this->assertDatabaseHas('shift_rosters', ['company_id' => $this->company->id, 'created_by' => $this->owner->id]);

        $logs = DB::table('audit_logs')->where('entity_type', 'ShiftRoster')->get();
        $this->assertCount(1, $logs); // satu catatan ringkasan untuk seluruh penyimpanan
        $this->assertSame($this->company->id, (int) $logs[0]->entity_id);
        $this->assertSame('ubah', $logs[0]->action);

        $summary = json_decode($logs[0]->new_value, true);
        $this->assertSame(2, $summary['set_shift']);
        $this->assertSame(1, $summary['set_off']);
        $this->assertSame(0, $summary['cleared']);
        $this->assertSame('2026-03-04', $summary['from']);
        $this->assertSame('2026-03-05', $summary['to']);
        $this->assertEqualsCanonicalizing([$this->e1, $this->e2], $summary['employee_ids']);
    }

    public function test_saving_again_overwrites_the_same_day(): void
    {
        $s2 = $this->makeShift($this->company, 'S2');
        $s3 = $this->makeShift($this->company, 'S3');
        $this->seedRoster($this->e1, '2026-03-04', $s2->id);

        $this->save([$this->entry($this->e1, '2026-03-04', 'shift', $s3->id)])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([[$this->e1, '2026-03-04', $s3->id]], $this->rosterRows());

        $this->save([$this->entry($this->e1, '2026-03-04', 'off')])->assertSessionHasNoErrors();
        $this->assertSame([[$this->e1, '2026-03-04', null]], $this->rosterRows());
    }

    public function test_clear_removes_the_roster_and_unchanged_entries_write_no_audit(): void
    {
        $s2 = $this->makeShift($this->company, 'S2');
        $this->seedRoster($this->e1, '2026-03-04', $s2->id);

        $this->save([$this->entry($this->e1, '2026-03-04', 'clear')])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([], $this->rosterRows());
        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'ShiftRoster')->count());

        // Mengosongkan sel yang memang kosong, atau menyimpan nilai yang sama: tidak ada perubahan
        $this->seedRoster($this->e2, '2026-03-05', $s2->id);
        $this->save([
            $this->entry($this->e1, '2026-03-04', 'clear'),
            $this->entry($this->e2, '2026-03-05', 'shift', $s2->id),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'ShiftRoster')->count());
        $this->assertSame([[$this->e2, '2026-03-05', $s2->id]], $this->rosterRows());
    }

    public function test_invalid_input_is_rejected(): void
    {
        $special = $this->makeShift($this->company, 'Khusus');

        $this->save([$this->entry($this->e1, '2026-03-04', 'libur')])->assertSessionHasErrors('entries.0.mode');
        $this->save([$this->entry($this->e1, '2026-03-04', 'shift')])->assertSessionHasErrors('entries.0.schedule_id');
        $this->save([$this->entry($this->e1, '04/03/2026', 'off')])->assertSessionHasErrors('entries.0.work_date');
        $this->save([$this->entry($this->e1, '2026-03-04', 'off'), $this->entry($this->e1, '2026-03-04', 'shift', $special->id)])
            ->assertSessionHasErrors('entries.1.work_date');
        $this->save([])->assertSessionHasErrors('entries');

        $many = [];
        for ($i = 0; $i < 1001; $i++) {
            $many[] = $this->entry($this->e1, '2026-03-04', 'off');
        }
        $this->save($many)->assertSessionHasErrors('entries');

        $this->assertSame([], $this->rosterRows());
    }

    public function test_employee_or_schedule_from_other_company_is_rejected(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $otherEmployee = $this->insertEmployee($other, $otherOwner, 'K001', active: true);
        $otherShift = $this->makeShift($other, 'Shift B');

        $this->save([$this->entry($otherEmployee, '2026-03-04', 'off')])->assertSessionHasErrors('entries.0.employee_id');
        $this->save([$this->entry($this->e1, '2026-03-04', 'shift', $otherShift->id)])->assertSessionHasErrors('entries.0.schedule_id');

        $this->assertSame([], $this->rosterRows());
    }

    public function test_inactive_employee_inactive_schedule_and_out_of_employment_are_rejected(): void
    {
        $inactiveEmployee = $this->insertEmployee($this->company, $this->owner, 'K009', active: false);
        $inactiveShift = $this->makeShift($this->company, 'Nonaktif', active: false);
        DB::table('employees')->where('id', $this->e2)->update(['start_date' => '2026-03-10']);

        $this->save([$this->entry($inactiveEmployee, '2026-03-04', 'off')])->assertSessionHasErrors('entries.0.employee_id');
        $this->save([$this->entry($this->e1, '2026-03-04', 'shift', $inactiveShift->id)])->assertSessionHasErrors('entries.0.schedule_id');
        $this->save([$this->entry($this->e2, '2026-03-09', 'off')])->assertSessionHasErrors('entries.0.work_date');

        $this->assertSame([], $this->rosterRows());
    }

    public function test_one_locked_entry_rejects_the_whole_save(): void
    {
        $special = $this->makeShift($this->company, 'Khusus');
        $this->mockAttendanceLock(false, ["{$this->e2}|2026-03-05" => true]);

        $this->save([
            $this->entry($this->e1, '2026-03-04', 'shift', $special->id), // sendiri valid
            $this->entry($this->e2, '2026-03-05', 'off'),                  // sudah punya absensi
        ])->assertSessionHasErrors('entries.1.work_date');

        $this->assertSame([], $this->rosterRows());
        $this->assertSame(0, DB::table('audit_logs')->where('entity_type', 'ShiftRoster')->count());
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->actingAs($this->owner)->put(route('rosters.update'), [
            'entries' => [array_merge($this->entry($this->e1, '2026-03-04', 'off'), ['company_id' => $other->id])],
            'company_id' => $other->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shift_rosters', ['company_id' => $this->company->id, 'employee_id' => $this->e1]);
        $this->assertDatabaseMissing('shift_rosters', ['company_id' => $other->id]);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $employeeUser = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($employeeUser)->get(route('rosters.index'))->assertForbidden();
        $this->actingAs($employeeUser)->put(route('rosters.update'), ['entries' => [$this->entry($this->e1, '2026-03-04', 'off')]])->assertForbidden();
        $this->assertSame([], $this->rosterRows());

        auth()->logout();
        $this->get(route('rosters.index'))->assertRedirect();
    }
}
