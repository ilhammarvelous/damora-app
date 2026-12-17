<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class ShiftSubmissionTest extends TestCase
{
    use CreatesLocations;
    use CreatesTenants;
    use CreatesWorkSchedules;
    use CreatesLeaves;
    use RefreshDatabase;

    private Company $company;
    private User $owner;
    private int $office;
    private WorkSchedule $morning;
    private WorkSchedule $night;
    private int $a;
    private int $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->office = $this->insertLocation($this->company, 'Kantor Pusat');
        $this->morning = $this->makeShiftHours($this->company, 'Pagi');
        $this->night = $this->makeShiftHours($this->company, 'Malam', '22:00', '06:00', '01:00', '02:00');
        $this->a = $this->shiftEmployee('K001');
        $this->b = $this->shiftEmployee('K002');
    }

    private function day(int $offset): string
    {
        return now('Asia/Jakarta')->addDays($offset)->toDateString();
    }

    // Karyawan aktif yang ditempatkan di kantor dan memakai jam kerja bertipe Shift
    private function shiftEmployee(string $code, bool $active = true): int
    {
        $id = $this->insertEmployee($this->company, $this->owner, $code, $active);
        $this->placeEmployee($this->company, $this->office, $id, $this->owner->id);
        $this->assignSchedule($id, $this->morning);

        return $id;
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'location_id' => $this->office,
            'start_date' => $this->day(2),
            'end_date' => $this->day(4),
            'entries' => [
                ['employee_id' => $this->a, 'work_date' => $this->day(2), 'work_schedule_id' => $this->morning->id],
                ['employee_id' => $this->a, 'work_date' => $this->day(3), 'work_schedule_id' => null], // libur
                ['employee_id' => $this->b, 'work_date' => $this->day(2), 'work_schedule_id' => $this->night->id],
            ],
        ], $override);
    }

    private function submit(array $override = [])
    {
        return $this->actingAs($this->owner)->post(route('shift-submissions.store'), $this->payload($override));
    }

    private function submissionId(): int
    {
        return (int) DB::table('shift_submissions')->orderByDesc('id')->value('id');
    }

    private function entry(int $employeeId, int $offset, ?int $scheduleId): array
    {
        return ['employee_id' => $employeeId, 'work_date' => $this->day($offset), 'work_schedule_id' => $scheduleId];
    }

    public function test_owner_can_submit_a_schedule_with_audit_and_nothing_applies_yet(): void
    {
        $this->submit()->assertRedirect(route('shift-submissions.index'))->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengajuan jadwal shift berhasil dikirim dan menunggu persetujuan.');

        $submission = DB::table('shift_submissions')->first();
        $this->assertSame($this->company->id, $submission->company_id);
        $this->assertSame($this->office, $submission->location_id);
        $this->assertSame('menunggu', $submission->status);
        $this->assertSame(2, (int) $submission->manpower);
        $this->assertSame($this->owner->id, $submission->submitted_by);
        $this->assertNull($submission->decided_by);

        $this->assertSame(3, DB::table('shift_submission_entries')->where('shift_submission_id', $submission->id)->count());
        $this->assertNull(DB::table('shift_submission_entries')->where('employee_id', $this->a)->where('work_date', $this->day(3))->value('work_schedule_id'));
        $this->assertSame(0, DB::table('employee_shifts')->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'ShiftSubmission', 'entity_id' => $submission->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->submit(['location_id' => null])->assertSessionHasErrors('location_id');
        $this->submit(['start_date' => '07/12/2026'])->assertSessionHasErrors('start_date');
        $this->submit(['end_date' => $this->day(1)])->assertSessionHasErrors('end_date');   // selesai sebelum mulai
        $this->submit(['entries' => []])->assertSessionHasErrors('entries');
        $this->submit(['entries' => [['employee_id' => 'x', 'work_date' => $this->day(2)]]])->assertSessionHasErrors('entries.0.employee_id');
        $this->submit(['entries' => [['employee_id' => $this->a, 'work_date' => 'besok']]])->assertSessionHasErrors('entries.0.work_date');

        $this->submit(['end_date' => $this->day(40)])->assertSessionHasErrors('entries');   // periode lebih dari 31 hari
        $this->submit(['entries' => [$this->entry($this->a, 2, $this->morning->id), $this->entry($this->a, 2, null)]])->assertSessionHasErrors('entries'); // sel kembar
        $this->submit(['entries' => [$this->entry($this->a, 5, $this->morning->id)]])->assertSessionHasErrors('entries');                              // di luar periode
        $this->submit(['start_date' => $this->day(-3), 'end_date' => $this->day(2), 'entries' => [$this->entry($this->a, -1, $this->morning->id)]])
            ->assertSessionHasErrors('entries');                                                                                                          // tanggal lewat

        $this->assertDatabaseCount('shift_submissions', 0);
        $this->assertDatabaseCount('shift_submission_entries', 0);
    }

    public function test_location_must_belong_to_the_company_and_be_active(): void
    {
        $other = $this->createCompany('PT B');
        $foreign = $this->insertLocation($other, 'Milik B');
        $inactive = $this->insertLocation($this->company, 'Tutup', 'atur_lokasi', false);

        $this->submit(['location_id' => $foreign])->assertSessionHasErrors('location_id');
        $this->submit(['location_id' => $inactive])->assertSessionHasErrors('location_id');
        $this->submit(['location_id' => 999999])->assertSessionHasErrors('location_id');

        $this->assertDatabaseCount('shift_submissions', 0);
    }

    public function test_employees_and_schedules_must_be_valid_for_a_shift_submission(): void
    {
        $other = $this->createCompany('PT B');
        $foreignOwner = $this->createOwner($other, 'owner@b.test');
        $foreignEmployee = $this->insertEmployee($other, $foreignOwner, 'K001', true);

        $notPlaced = $this->insertEmployee($this->company, $this->owner, 'K010', true);
        $this->assignSchedule($notPlaced, $this->morning);

        $officeWorker = $this->insertEmployee($this->company, $this->owner, 'K011', true);
        $this->placeEmployee($this->company, $this->office, $officeWorker, $this->owner->id);
        $this->assignSchedule($officeWorker, $this->makeOffice($this->company));

        $noSchedule = $this->insertEmployee($this->company, $this->owner, 'K012', true);
        $this->placeEmployee($this->company, $this->office, $noSchedule, $this->owner->id);

        $inactive = $this->shiftEmployee('K013', false);

        foreach ([$foreignEmployee, $notPlaced, $officeWorker, $noSchedule, $inactive, 999999] as $employeeId) {
            $this->submit(['entries' => [$this->entry($employeeId, 2, $this->morning->id)]])->assertSessionHasErrors('entries');
        }

        $inactiveShift = $this->makeShiftHours($this->company, 'Nonaktif', active: false);
        $foreignShift = $this->makeShiftHours($other, 'Milik B');
        $officeSchedule = $this->makeOffice($this->company, 'Kantoran');

        foreach ([$inactiveShift->id, $foreignShift->id, $officeSchedule->id, 999999] as $scheduleId) {
            $this->submit(['entries' => [$this->entry($this->a, 2, $scheduleId)]])->assertSessionHasErrors('entries');
        }

        $this->assertDatabaseCount('shift_submissions', 0);
        $this->assertDatabaseCount('shift_submission_entries', 0);
    }

    public function test_dates_with_attendance_are_locked_but_leave_days_are_not(): void
    {
        $this->insertAttendanceDayRow($this->company, $this->a, $this->day(2), 'tepat_waktu');

        $this->submit()->assertSessionHasErrors('entries');
        $this->assertDatabaseCount('shift_submissions', 0);

        // Hari izin: baris absensi berstatus izin wajib terhubung ke pengajuan izin
        $leave = $this->insertLeave($this->company, $this->a, $this->makeLeaveType($this->company)->id, $this->day(2), $this->day(2), 'disetujui', $this->owner->id);
        DB::table('attendance_days')->where('employee_id', $this->a)->update(['status' => 'izin', 'leave_request_id' => $leave]);

        $this->submit()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('shift_submissions', 1);
    }

    public function test_pending_cells_cannot_be_submitted_twice_but_rejected_ones_can(): void
    {
        $this->submit()->assertSessionHasNoErrors();

        $this->submit()->assertSessionHasErrors('entries');                                                                 // sel yang sama masih menunggu
        $this->submit(['entries' => [$this->entry($this->a, 4, $this->morning->id)]])->assertSessionHasNoErrors();         // tanggal lain boleh
        $this->assertDatabaseCount('shift_submissions', 2);

        DB::table('shift_submissions')->orderBy('id')->limit(1)->update(['status' => 'ditolak', 'decided_by' => $this->owner->id, 'decided_at' => now()]);
        $this->submit()->assertSessionHasNoErrors();                                                                        // setelah ditolak, boleh diajukan lagi
        $this->assertDatabaseCount('shift_submissions', 3);
    }

    public function test_approving_applies_every_cell_and_overwrites_existing_ones(): void
    {
        $this->insertEmployeeShift($this->company, $this->a, $this->day(2), $this->night->id, $this->owner->id); // jadwal lama yang akan tertimpa
        $this->submit()->assertSessionHasNoErrors();
        $id = $this->submissionId();

        $this->actingAs($this->owner)->getJson(route('shift-submissions.show', $id))->assertOk()->assertJsonPath('overwrites', 1);

        $this->actingAs($this->owner)->post(route('shift-submissions.approve', $id), ['decision_note' => 'Sesuai kebutuhan'])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengajuan jadwal shift disetujui dan jadwal mulai berlaku.');

        $submission = DB::table('shift_submissions')->where('id', $id)->first();
        $this->assertSame('disetujui', $submission->status);
        $this->assertSame($this->owner->id, $submission->decided_by);
        $this->assertNotNull($submission->decided_at);
        $this->assertSame('Sesuai kebutuhan', $submission->decision_note);

        $shift = fn (int $employee, int $offset) => DB::table('employee_shifts')->where('employee_id', $employee)->where('work_date', $this->day($offset))->first();

        $this->assertSame($this->morning->id, (int) $shift($this->a, 2)->work_schedule_id);   // menimpa jadwal malam
        $this->assertSame($id, (int) $shift($this->a, 2)->submission_id);
        $this->assertNull($shift($this->a, 3)->work_schedule_id);                              // libur
        $this->assertSame($this->night->id, (int) $shift($this->b, 2)->work_schedule_id);
        $this->assertSame(3, DB::table('employee_shifts')->count());
        $this->assertSame($this->company->id, (int) $shift($this->b, 2)->company_id);

        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'ShiftSubmission', 'entity_id' => $id, 'action' => 'ubah', 'reason' => 'Pengajuan jadwal shift disetujui.']);

        // Sudah diputuskan: tidak bisa diputuskan lagi
        $this->actingAs($this->owner)->post(route('shift-submissions.approve', $id))->assertSessionHasErrors('submission');
        $this->actingAs($this->owner)->post(route('shift-submissions.reject', $id), ['decision_note' => 'Terlambat'])->assertSessionHasErrors('submission');
    }

    public function test_rejecting_needs_a_reason_and_applies_nothing(): void
    {
        $this->submit()->assertSessionHasNoErrors();
        $id = $this->submissionId();

        $this->actingAs($this->owner)->post(route('shift-submissions.reject', $id))->assertSessionHasErrors('decision_note');
        $this->actingAs($this->owner)->post(route('shift-submissions.reject', $id), ['decision_note' => str_repeat('a', 501)])->assertSessionHasErrors('decision_note');
        $this->assertDatabaseHas('shift_submissions', ['id' => $id, 'status' => 'menunggu']);

        $this->actingAs($this->owner)->post(route('shift-submissions.reject', $id), ['decision_note' => 'Kurang manpower'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan jadwal shift ditolak.');

        $this->assertDatabaseHas('shift_submissions', ['id' => $id, 'status' => 'ditolak', 'decision_note' => 'Kurang manpower', 'decided_by' => $this->owner->id]);
        $this->assertDatabaseCount('employee_shifts', 0);
        $this->actingAs($this->owner)->post(route('shift-submissions.approve', $id))->assertSessionHasErrors('submission');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'ShiftSubmission', 'entity_id' => $id, 'reason' => 'Pengajuan jadwal shift ditolak.']);
    }

    public function test_approval_is_refused_when_an_employee_became_inactive_or_attendance_appeared(): void
    {
        $this->submit()->assertSessionHasNoErrors();
        $id = $this->submissionId();

        DB::table('employees')->where('id', $this->b)->update(['status' => 'nonaktif']);
        $this->actingAs($this->owner)->post(route('shift-submissions.approve', $id))->assertSessionHasErrors('submission');
        DB::table('employees')->where('id', $this->b)->update(['status' => 'aktif']);

        $this->insertAttendanceDayRow($this->company, $this->a, $this->day(2), 'tepat_waktu');
        $this->actingAs($this->owner)->post(route('shift-submissions.approve', $id))->assertSessionHasErrors('submission');

        $this->assertDatabaseHas('shift_submissions', ['id' => $id, 'status' => 'menunggu']);
        $this->assertDatabaseCount('employee_shifts', 0);
    }

    public function test_show_returns_the_submission_rows_and_days(): void
    {
        $this->submit()->assertSessionHasNoErrors();
        $id = $this->submissionId();

        $this->actingAs($this->owner)->getJson(route('shift-submissions.show', $id))->assertOk()
            ->assertJsonPath('submission.status', 'menunggu')
            ->assertJsonPath('submission.manpower', 2)
            ->assertJsonPath('submission.location_name', 'Kantor Pusat')
            ->assertJsonPath('overwrites', 0)
            ->assertJsonCount(3, 'days')
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.employee_code', 'K001')
            ->assertJsonPath('rows.0.cells.'.$this->day(2).'.schedule_name', 'Pagi')
            ->assertJsonPath('rows.0.cells.'.$this->day(3).'.schedule_id', null)
            ->assertJsonPath('rows.1.cells.'.$this->day(2).'.schedule_name', 'Malam');
    }

    public function test_index_lists_own_company_with_tabs_counts_and_search(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertSubmission($this->company, $this->owner->id, $this->day(1), $this->day(2), 'menunggu');
        $this->insertSubmission($this->company, $this->owner->id, $this->day(3), $this->day(4), 'disetujui');
        $this->insertSubmission($this->company, $this->owner->id, $this->day(5), $this->day(6), 'disetujui');
        $this->insertSubmission($this->company, $this->owner->id, $this->day(7), $this->day(8), 'ditolak');
        $this->insertSubmission($other, $otherOwner->id, $this->day(1), $this->day(2), 'menunggu');

        $this->actingAs($this->owner)->get(route('shift-submissions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('shift-submissions/index', false)
                ->has('submissions.data', 4)
                ->where('submissions.data.0.start_date', $this->day(7))   // terbaru lebih dulu
                ->where('counts', ['semua' => 4, 'menunggu' => 1, 'disetujui' => 2, 'ditolak' => 1])
                ->where('filters.tab', 'semua')
                ->missing('submissions.data.0.company_id'));

        $rows = fn (array $query) => count($this->actingAs($this->owner)->get(route('shift-submissions.index', $query))->viewData('page')['props']['submissions']['data']);

        $this->assertSame(1, $rows(['tab' => 'menunggu']));
        $this->assertSame(2, $rows(['tab' => 'disetujui']));
        $this->assertSame(1, $rows(['tab' => 'ditolak']));
        $this->assertSame(4, $rows(['tab' => 'tidak-dikenal']));
        $this->assertSame(4, $rows(['search' => 'kantor pusat']));
        $this->assertSame(0, $rows(['search' => 'tidak ada']));
    }

    // public function test_create_page_lists_shift_employees_shifts_and_locked_cells(): void
    // {
    //     // Pengecoh: karyawan office, karyawan shift yang belum ditempatkan, dan karyawan nonaktif
    //     $officeWorker = $this->insertEmployee($this->company, $this->owner, 'K020', true);
    //     $this->placeEmployee($this->company, $this->office, $officeWorker, $this->owner->id);
    //     $this->assignSchedule($officeWorker, $this->makeOffice($this->company));
    //     $notPlaced = $this->insertEmployee($this->company, $this->owner, 'K021', true);
    //     $this->assignSchedule($notPlaced, $this->morning);
    //     $this->shiftEmployee('K022', false);

    //     $this->insertEmployeeShift($this->company, $this->a, $this->day(2), $this->morning->id, $this->owner->id);
    //     $this->insertAttendanceDayRow($this->company, $this->b, $this->day(2), 'tepat_waktu');
    //     $this->submit(['entries' => [$this->entry($this->a, 4, $this->morning->id)], 'end_date' => $this->day(4)])->assertSessionHasNoErrors();

    //     $this->actingAs($this->owner)->get(route('shift-submissions.create', ['week' => $this->day(2)]))
    //         ->assertInertia(fn (Assert $page) => $page
    //             ->component('shift-submissions/create', false)
    //             ->where('location.id', $this->office)
    //             ->has('employees', 2)
    //             ->where('employees.0.employee_code', 'K001')
    //             ->where('employees.1.employee_code', 'K002')
    //             ->has('shifts', 2)
    //             ->where('shifts.0.name', 'Malam')
    //             ->where('shifts.0.crosses_midnight', true)
    //             ->where('shifts.1.start_time', '08:00')
    //             ->where('locked', [$this->b.'|'.$this->day(2)])
    //             ->where('pending', [$this->a.'|'.$this->day(4)])
    //             ->where('limits.max_days', 31)
    //             ->has('week.days', 7)
    //             ->where('current.0.employee_id', $this->a));
    // }

    public function test_create_page_lists_shift_employees_shifts_and_locked_cells(): void
    {
        // Minggu depan selalu di masa depan dan selalu satu minggu penuh
        $monday = now('Asia/Jakarta')->startOfWeek()->addWeek();
        $tuesday = $monday->copy()->addDay()->toDateString();
        $thursday = $monday->copy()->addDays(3)->toDateString();

        // Pengecoh: karyawan office, karyawan shift yang belum ditempatkan, dan karyawan nonaktif
        $officeWorker = $this->insertEmployee($this->company, $this->owner, 'K020', true);
        $this->placeEmployee($this->company, $this->office, $officeWorker, $this->owner->id);
        $this->assignSchedule($officeWorker, $this->makeOffice($this->company));
        $notPlaced = $this->insertEmployee($this->company, $this->owner, 'K021', true);
        $this->assignSchedule($notPlaced, $this->morning);
        $this->shiftEmployee('K022', false);

        $this->insertEmployeeShift($this->company, $this->a, $tuesday, $this->morning->id, $this->owner->id);
        $this->insertAttendanceDayRow($this->company, $this->b, $tuesday, 'tepat_waktu');
        $this->submit([
            'start_date' => $tuesday,
            'end_date' => $thursday,
            'entries' => [['employee_id' => $this->a, 'work_date' => $thursday, 'work_schedule_id' => $this->morning->id]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get(route('shift-submissions.create', ['week' => $tuesday]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('shift-submissions/create', false)
                ->where('location.id', $this->office)
                ->has('employees', 2)
                ->where('employees.0.employee_code', 'K001')
                ->where('employees.1.employee_code', 'K002')
                ->has('shifts', 2)
                ->where('shifts.0.name', 'Malam')
                ->where('shifts.0.crosses_midnight', true)
                ->where('shifts.1.start_time', '08:00')
                ->where('locked', [$this->b.'|'.$tuesday])
                ->where('pending', [$this->a.'|'.$thursday])
                ->where('limits.max_days', 31)
                ->has('week.days', 7)
                ->where('current.0.employee_id', $this->a));
    }

    public function test_create_page_without_any_office_is_empty(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');

        $this->actingAs($otherOwner)->get(route('shift-submissions.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('shift-submissions/create', false)
                ->where('location', null)
                ->where('employees', [])
                ->where('shifts', []));
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $id = $this->insertSubmission($this->company, $this->owner->id, $this->day(1), $this->day(2));
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('shift-submissions.index'))->assertForbidden();
        $this->actingAs($user)->get(route('shift-submissions.create'))->assertForbidden();
        $this->actingAs($user)->post(route('shift-submissions.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->getJson(route('shift-submissions.show', $id))->assertForbidden();
        $this->actingAs($user)->post(route('shift-submissions.approve', $id))->assertForbidden();
        $this->actingAs($user)->post(route('shift-submissions.reject', $id), ['decision_note' => 'x'])->assertForbidden();
        $this->assertDatabaseHas('shift_submissions', ['id' => $id, 'status' => 'menunggu']);

        auth()->logout();
        $this->get(route('shift-submissions.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_submission(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $id = $this->insertSubmission($other, $otherOwner->id, $this->day(1), $this->day(2));

        $this->actingAs($this->owner)->getJson(route('shift-submissions.show', $id))->assertNotFound();
        $this->actingAs($this->owner)->post(route('shift-submissions.approve', $id))->assertNotFound();
        $this->actingAs($this->owner)->post(route('shift-submissions.reject', $id), ['decision_note' => 'x'])->assertNotFound();

        $this->assertDatabaseHas('shift_submissions', ['id' => $id, 'status' => 'menunggu']);
    }
}
