<?php

namespace Tests\Feature;

use App\Actions\LeaveRequests\CreateLeaveRequest;
use App\Enums\LeaveRequestStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\WorkSchedule;
use App\Models\User;
use App\Services\Schedule\AttendanceLock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

/*
 * Kalender uji (tetap, tidak bergantung tanggal hari ini):
 *   Senin 2030-04-29 sampai Jumat 2030-05-03 (Rabu 2030-05-01), Sabtu 2030-05-04, Minggu 2030-05-05
 *   Senin 2030-05-06 sampai Jumat 2030-05-10
 *   Senin 2030-06-03 sampai Jumat 2030-06-07, Senin 2030-06-10 sampai Jumat 2030-06-14
 *   Masa lalu: Senin 2024-03-04 sampai Jumat 2024-03-08
 * Shift default berlaku Senin sampai Jumat.
 */
class LeaveRequestTest extends TestCase
{
    use CreatesLeaves;
    use CreatesWorkSchedules;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;
    private LeaveType $izin;
    private WorkSchedule $office;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->office = $this->makeOffice($this->company, 'Office Hour', [1, 2, 3, 4, 5], '08:00', '16:00');
        $this->izin = $this->makeLeaveType($this->company, 'Izin', 'izin', 3.0);
    }

    private function employeeId(string $code = 'K001'): int
    {
        $id = $this->insertEmployee($this->company, $this->owner, $code, active: true);
        $this->assignSchedule($id, $this->office); // jam kerja Office: Senin sampai Jumat

        return $id;
    }

    /** @return array<string, mixed> */
    private function payload(int $employeeId, ?int $typeId, string $from, string $to, array $override = []): array
    {
        return array_merge([
            'employee_id' => $employeeId,
            'leave_type_id' => $typeId ?? $this->izin->id,
            'start_date' => $from,
            'end_date' => $to,
            'reason' => 'Keperluan keluarga',
            'approve_now' => true,
        ], $override);
    }

    private function store(array $payload)
    {
        return $this->actingAs($this->owner)->post(route('leave-requests.store'), $payload);
    }

    private function decide(int $id, array $body)
    {
        return $this->actingAs($this->owner)->patch(route('leave-requests.decide', $id), $body);
    }

    private function cancel(int $id, array $body)
    {
        return $this->actingAs($this->owner)->patch(route('leave-requests.cancel', $id), $body);
    }

    private function lastLeave(): object
    {
        return DB::table('leave_requests')->orderByDesc('id')->first();
    }

    public function test_owner_records_and_approves_leave_marking_work_days(): void
    {
        $employee = $this->employeeId();

        $this->store($this->payload($employee, null, '2030-04-29', '2030-05-03'))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Izin berhasil dicatat dan disetujui.');

        $leave = $this->lastLeave();
        $this->assertSame($this->company->id, $leave->company_id);
        $this->assertSame($employee, $leave->employee_id);
        $this->assertSame('disetujui', $leave->status);
        $this->assertSame('5.0', $leave->total_days);
        $this->assertSame($this->owner->id, $leave->requested_by);
        $this->assertSame($this->owner->id, $leave->decided_by);
        $this->assertNotNull($leave->decided_at);

        $this->assertSame([
            '2030-04-29' => 'izin', '2030-04-30' => 'izin', '2030-05-01' => 'izin', '2030-05-02' => 'izin', '2030-05-03' => 'izin',
        ], $this->attendanceByDate($employee));
        $this->assertSame(5, DB::table('attendance_days')->where('leave_request_id', $leave->id)->count());
        $this->assertNotNull(DB::table('attendance_days')->where('leave_request_id', $leave->id)->value('schedule_id'));

        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $leave->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $leave->id, 'action' => 'setujui']);
    }

    public function test_leave_can_be_recorded_as_pending_without_marking_days(): void
    {
        $employee = $this->employeeId();

        $this->store($this->payload($employee, null, '2030-05-06', '2030-05-08', ['approve_now' => false]))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengajuan izin berhasil dicatat dan menunggu keputusan.');

        $leave = $this->lastLeave();
        $this->assertSame('menunggu', $leave->status);
        $this->assertNull($leave->decided_by);
        $this->assertNull($leave->decided_at);
        $this->assertSame([], $this->attendanceByDate($employee));
        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $leave->id, 'entity_type' => 'LeaveRequest', 'action' => 'setujui']);
    }

    public function test_employee_can_submit_for_self_as_pending_but_not_approve_or_submit_for_others(): void
    {
        $mine = $this->employeeId('K001');
        $others = $this->employeeId('K002');
        $mineModel = Employee::withoutGlobalScopes()->listing()->findOrFail($mine);
        $othersModel = Employee::withoutGlobalScopes()->listing()->findOrFail($others);
        $user = User::findOrFail($mineModel->user_id);
        $action = app(CreateLeaveRequest::class);
        $data = ['leave_type_id' => $this->izin->id, 'start_date' => '2030-05-06', 'end_date' => '2030-05-07', 'reason' => 'Urusan keluarga'];

        $result = $action->execute($user, $mineModel, $data, null, false);

        $this->assertFalse($result['approved']);
        $this->assertSame(LeaveRequestStatus::PENDING, $result['leave']->status);
        $this->assertDatabaseHas('leave_requests', ['id' => $result['leave']->id, 'employee_id' => $mine, 'requested_by' => $user->id, 'status' => 'menunggu', 'decided_by' => null]);

        foreach ([[$mineModel, true], [$othersModel, false]] as [$target, $approve]) {
            try {
                $action->execute($user, $target, array_merge($data, ['start_date' => '2030-05-13', 'end_date' => '2030-05-14']), null, $approve);
                $this->fail('Karyawan seharusnya tidak diizinkan.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseCount('leave_requests', 1);
    }

    public function test_holidays_and_weekends_are_not_counted(): void
    {
        $employee = $this->employeeId();
        $this->makeHoliday($this->company, '2030-05-01', 'Libur Uji');

        $this->store($this->payload($employee, null, '2030-04-29', '2030-05-05'))->assertSessionHasNoErrors();

        $this->assertSame('4.0', $this->lastLeave()->total_days);
        $this->assertSame(['2030-04-29', '2030-04-30', '2030-05-02', '2030-05-03'], array_keys($this->attendanceByDate($employee)));
    }

    public function test_range_without_work_days_is_rejected(): void
    {
        $employee = $this->employeeId();

        $this->store($this->payload($employee, null, '2030-05-04', '2030-05-05'))->assertSessionHasErrors('start_date');

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_invalid_input_is_rejected_without_creating_anything(): void
    {
        $employee = $this->employeeId();
        $post = fn (array $override) => $this->store($this->payload($employee, null, '2030-05-06', '2030-05-10', $override));

        $post(['reason' => ''])->assertSessionHasErrors('reason');
        $post(['reason' => str_repeat('a', 1001)])->assertSessionHasErrors('reason');
        $post(['start_date' => '06/05/2030'])->assertSessionHasErrors('start_date');
        $post(['start_date' => '1999-01-01'])->assertSessionHasErrors('start_date');
        $post(['end_date' => '2030-05-01'])->assertSessionHasErrors('end_date');
        $post(['start_date' => '2030-01-01', 'end_date' => '2030-06-01'])->assertSessionHasErrors('end_date'); // lebih dari 120 hari
        $post(['leave_type_id' => null])->assertSessionHasErrors('leave_type_id');
        $post(['employee_id' => null])->assertSessionHasErrors('employee_id');
        $post(['approve_now' => null])->assertSessionHasErrors('approve_now');

        $this->assertDatabaseCount('leave_requests', 0);
        $this->assertDatabaseCount('attendance_days', 0);
    }

    public function test_employee_and_type_must_belong_to_this_company_and_be_active(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', active: true);
        $foreignType = $this->makeLeaveType($other, 'Milik B');
        $inactiveEmployee = $this->insertEmployee($this->company, $this->owner, 'K009', active: false);
        $inactiveType = $this->makeLeaveType($this->company, 'Nonaktif', 'cuti', null, active: false);
        $mine = $this->employeeId();

        $this->store($this->payload($foreignEmployee, null, '2030-05-06', '2030-05-10'))->assertSessionHasErrors('employee_id');
        $this->store($this->payload($mine, $foreignType->id, '2030-05-06', '2030-05-10'))->assertSessionHasErrors('leave_type_id');
        $this->store($this->payload($inactiveEmployee, null, '2030-05-06', '2030-05-10'))->assertSessionHasErrors('employee_id');
        $this->store($this->payload($mine, $inactiveType->id, '2030-05-06', '2030-05-10'))->assertSessionHasErrors('leave_type_id');

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_overlapping_active_requests_are_rejected_but_inactive_ones_are_not(): void
    {
        $employee = $this->employeeId();

        $this->store($this->payload($employee, null, '2030-04-29', '2030-05-03', ['approve_now' => false]))->assertSessionHasNoErrors();
        $first = (int) $this->lastLeave()->id;

        $this->store($this->payload($employee, null, '2030-05-02', '2030-05-06'))->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('leave_requests', 1);

        // Setelah dibatalkan, rentang itu bebas dipakai
        $this->cancel($first, ['reason' => 'Salah tanggal'])->assertSessionHasNoErrors();
        $this->store($this->payload($employee, null, '2030-05-02', '2030-05-06'))->assertSessionHasNoErrors();

        // Berurutan tanpa tumpang tindih
        $this->store($this->payload($employee, null, '2030-05-07', '2030-05-08'))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('leave_requests', 3);
    }

    public function test_existing_attendance_blocks_but_absent_days_can_be_corrected(): void
    {
        $employee = $this->employeeId();
        $this->insertAttendanceDay($this->company, $employee, '2024-03-06', 'tepat_waktu');

        $this->store($this->payload($employee, null, '2024-03-04', '2024-03-08'))->assertSessionHasErrors('start_date');
        $this->store($this->payload($employee, null, '2024-03-04', '2024-03-08', ['approve_now' => false]))->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('leave_requests', 0);
        $this->assertSame(['2024-03-06' => 'tepat_waktu'], $this->attendanceByDate($employee));

        // Hari berstatus alpa boleh dikoreksi menjadi izin
        DB::table('attendance_days')->where('employee_id', $employee)->delete();
        $this->insertAttendanceDay($this->company, $employee, '2024-03-05', 'alpa');

        $this->store($this->payload($employee, null, '2024-03-04', '2024-03-08'))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(5, DB::table('attendance_days')->where('employee_id', $employee)->count()); // tidak ada baris ganda
        $this->assertSame(5, DB::table('attendance_days')->where('employee_id', $employee)->where('status', 'izin')->count());
        $this->assertNotNull(DB::table('attendance_days')->where('employee_id', $employee)->where('work_date', '2024-03-05')->value('leave_request_id'));
    }

    public function test_marked_leave_days_do_not_lock_schedule_changes(): void
    {
        $employee = $this->employeeId();
        $this->store($this->payload($employee, null, '2030-04-29', '2030-05-03'))->assertSessionHasNoErrors();
        $lock = app(AttendanceLock::class);

        $this->assertFalse($lock->hasAttendance([$employee], '2030-04-29', '2030-05-03'));
        $this->assertSame([], $lock->lockedMap([$employee], '2030-04-29', '2030-05-03'));

        $this->insertAttendanceDay($this->company, $employee, '2030-05-06', 'tepat_waktu');

        $this->assertTrue($lock->hasAttendance([$employee], '2030-05-06', '2030-05-06'));
        $this->assertSame(["{$employee}|2030-05-06" => true], $lock->lockedMap([$employee], '2030-04-29', '2030-05-10'));
    }

    public function test_quota_warning_is_given_but_request_is_not_rejected(): void
    {
        $employee = $this->employeeId();

        $this->store($this->payload($employee, null, '2030-06-03', '2030-06-07', ['approve_now' => false]))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'menunggu keputusan')
                && str_contains($message, 'Juni 2030')
                && str_contains($message, 'menjadi 5 hari dari kuota 3 hari')
                && str_contains($message, 'kelebihan 2 hari'));

        $this->decide((int) $this->lastLeave()->id, ['decision' => 'approve'])->assertSessionHasNoErrors();

        // Pemakaian yang sudah disetujui ikut dihitung pada pengajuan berikutnya
        $this->store($this->payload($employee, null, '2030-06-10', '2030-06-14'))
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'menjadi 10 hari') && str_contains($message, 'kelebihan 7 hari'));

        $this->assertDatabaseCount('leave_requests', 2);
    }

    public function test_quota_is_counted_per_calendar_month_and_only_for_counted_types(): void
    {
        $employee = $this->employeeId();
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null);

        // April 2 hari dan Mei 3 hari: tidak ada bulan yang melewati kuota 3 hari
        $this->store($this->payload($employee, null, '2030-04-29', '2030-05-03'))
            ->assertSessionHas('success', 'Izin berhasil dicatat dan disetujui.');

        // Jenis yang tidak dihitung ke kuota tidak pernah memberi peringatan
        $this->store($this->payload($employee, $sakit->id, '2030-06-03', '2030-06-14'))
            ->assertSessionHas('success', 'Izin berhasil dicatat dan disetujui.');
    }

    public function test_attachment_rules_and_storage(): void
    {
        $employee = $this->employeeId();
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null, requiresAttachment: true);
        $post = fn (array $override) => $this->store($this->payload($employee, $sakit->id, '2030-05-06', '2030-05-10', $override));

        $post([])->assertSessionHasErrors('attachment'); // wajib untuk jenis ini
        $post(['attachment' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf')])->assertSessionHasErrors('attachment');
        $post(['attachment' => UploadedFile::fake()->createWithContent('palsu.pdf', 'ini bukan pdf')])->assertSessionHasErrors('attachment');
        $post(['attachment' => UploadedFile::fake()->create('dokumen.docx', 10, 'application/msword')])->assertSessionHasErrors('attachment');
        $this->assertDatabaseCount('leave_requests', 0);
        // $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseMissing('files', ['purpose' => 'leave_attachment']);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
        $post(['attachment' => UploadedFile::fake()->createWithContent('Surat Dokter.pdf', $pdf)])->assertRedirect()->assertSessionHasNoErrors();

        $leave = $this->lastLeave();
        $file = DB::table('files')->where('id', $leave->attachment_file_id)->first();
        $this->assertSame('leave_attachment', $file->purpose);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertSame($this->company->id, $file->company_id);
        $this->assertSame('2031-05-10', $file->retain_until); // hari terakhir izin ditambah 12 bulan
        $this->assertMatchesRegularExpression('#^leave-attachment/\d+/[a-z0-9]{12}_surat-dokter\.pdf$#', $file->storage_key);
        $this->assertSame($pdf, Storage::disk('local')->get($file->storage_key));
    }

    public function test_image_attachment_is_reencoded_as_jpeg(): void
    {
        $employee = $this->employeeId();
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null);

        $this->store($this->payload($employee, $sakit->id, '2030-05-06', '2030-05-08', [
            'attachment' => UploadedFile::fake()->image('surat.png', 2000, 1000),
        ]))->assertSessionHasNoErrors();

        $file = DB::table('files')->where('purpose', 'leave_attachment')->first();
        $this->assertSame('image/jpeg', $file->mime_type);
        $info = getimagesizefromstring(Storage::disk('local')->get($file->storage_key));
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame(1280, $info[0]);
    }

    public function test_failed_creation_leaves_no_file_behind(): void
    {
        $employee = $this->employeeId();
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null);
        $this->store($this->payload($employee, $sakit->id, '2030-05-06', '2030-05-10', ['approve_now' => false]))->assertSessionHasNoErrors();

        // Bertumpuk: lampiran tidak boleh tertinggal di penyimpanan
        $this->store($this->payload($employee, $sakit->id, '2030-05-08', '2030-05-09', [
            'attachment' => UploadedFile::fake()->image('surat.jpg', 600, 600),
        ]))->assertSessionHasErrors('start_date');

        $this->assertDatabaseCount('leave_requests', 1);
        // $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseMissing('files', ['purpose' => 'leave_attachment']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_owner_can_approve_pending_request_and_days_are_recalculated(): void
    {
        $employee = $this->employeeId();
        $this->store($this->payload($employee, null, '2030-04-29', '2030-05-03', ['approve_now' => false]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;
        $this->assertSame('5.0', $this->lastLeave()->total_days);

        $this->makeHoliday($this->company, '2030-05-01', 'Libur Uji'); // berubah sejak pengajuan dibuat

        $this->decide($id, ['decision' => 'approve', 'note' => 'Silakan'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan izin disetujui.');

        $leave = $this->lastLeave();
        $this->assertSame('disetujui', $leave->status);
        $this->assertSame('4.0', $leave->total_days);
        $this->assertSame($this->owner->id, $leave->decided_by);
        $this->assertSame('Silakan', $leave->decision_note);
        $this->assertSame(['2030-04-29', '2030-04-30', '2030-05-02', '2030-05-03'], array_keys($this->attendanceByDate($employee)));

        $log = DB::table('audit_logs')->where('entity_type', 'LeaveRequest')->where('entity_id', $id)->where('action', 'setujui')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('total_days', $log->new_value);
    }

    public function test_owner_can_reject_with_a_reason(): void
    {
        $employee = $this->employeeId();
        $this->store($this->payload($employee, null, '2030-05-06', '2030-05-10', ['approve_now' => false]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;

        $this->decide($id, ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->decide($id, ['decision' => 'tunda'])->assertSessionHasErrors('decision');
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu']);

        $this->decide($id, ['decision' => 'reject', 'note' => 'Jadwal padat'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan izin ditolak.');

        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'ditolak', 'decided_by' => $this->owner->id, 'decision_note' => 'Jadwal padat']);
        $this->assertSame([], $this->attendanceByDate($employee));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $id, 'action' => 'tolak', 'reason' => 'Jadwal padat']);
    }

    public function test_decided_or_cancelled_requests_cannot_be_decided_again(): void
    {
        $employee = $this->employeeId();
        $approved = $this->insertLeave($this->company, $employee, $this->izin->id, '2030-05-06', '2030-05-06', 'disetujui', $this->owner->id);
        $cancelled = $this->insertLeave($this->company, $employee, $this->izin->id, '2030-05-07', '2030-05-07', 'dibatalkan', $this->owner->id);

        foreach ([$approved, $cancelled] as $id) {
            $this->decide($id, ['decision' => 'approve'])->assertSessionHasErrors('leave_request');
            $this->decide($id, ['decision' => 'reject', 'note' => 'X'])->assertSessionHasErrors('leave_request');
        }

        $this->assertDatabaseHas('leave_requests', ['id' => $approved, 'status' => 'disetujui']);
    }

        public function test_owner_can_cancel_a_pending_request_with_a_reason(): void
    {
        $employee = $this->employeeId();
        $this->store($this->payload($employee, null, '2030-05-06', '2030-05-10', ['approve_now' => false]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;

        $this->cancel($id, [])->assertSessionHasErrors('reason');
        $this->cancel($id, ['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu']);

        $this->cancel($id, ['reason' => '  Salah tanggal  '])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan izin dibatalkan.');

        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'dibatalkan']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $id, 'action' => 'batalkan', 'reason' => 'Salah tanggal']);
        $this->assertSame([], $this->attendanceByDate($employee));
    }

    public function test_rejected_and_cancelled_requests_cannot_be_cancelled(): void
    {
        $employee = $this->employeeId();
        $rejected = $this->insertLeave($this->company, $employee, $this->izin->id, '2030-05-06', '2030-05-06', 'ditolak', $this->owner->id);
        $cancelled = $this->insertLeave($this->company, $employee, $this->izin->id, '2030-05-07', '2030-05-07', 'dibatalkan', $this->owner->id);

        foreach ([$rejected, $cancelled] as $id) {
            $this->cancel($id, ['reason' => 'Coba batalkan'])->assertSessionHasErrors('leave_request');
        }

        $this->assertDatabaseHas('leave_requests', ['id' => $rejected, 'status' => 'ditolak']);
        $this->assertDatabaseHas('leave_requests', ['id' => $cancelled, 'status' => 'dibatalkan']);
    }

    public function test_cancelling_approved_leave_clears_future_days_and_turns_past_days_absent(): void
    {
        $employee = $this->employeeId();
        $pastDates = ['2024-03-04', '2024-03-05', '2024-03-06', '2024-03-07', '2024-03-08'];

        $this->store($this->payload($employee, null, '2024-03-04', '2024-03-08'))->assertSessionHasNoErrors();
        $past = (int) $this->lastLeave()->id;
        $this->store($this->payload($employee, null, '2030-05-06', '2030-05-10'))->assertSessionHasNoErrors();
        $future = (int) $this->lastLeave()->id;

        $this->assertSame(10, DB::table('attendance_days')->where('employee_id', $employee)->where('status', 'izin')->count());

        // Masa depan: baris penanda dihapus
        $this->cancel($future, ['reason' => 'Rencana berubah'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('attendance_days')->where('leave_request_id', $future)->count());
        $this->assertSame(array_fill_keys($pastDates, 'izin'), $this->attendanceByDate($employee));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $future, 'action' => 'batalkan']);

        // Masa lalu: tidak ada absensi di sana, jadi kembali menjadi alpa dan tidak lagi merujuk pengajuan
        $this->cancel($past, ['reason' => 'Salah catat'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(array_fill_keys($pastDates, 'alpa'), $this->attendanceByDate($employee));
        $this->assertSame(5, DB::table('attendance_days')->where('employee_id', $employee)->whereNull('leave_request_id')->count());

        // Rentang yang sama bisa dicatat ulang tanpa baris ganda
        $this->store($this->payload($employee, null, '2024-03-04', '2024-03-08'))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(5, DB::table('attendance_days')->where('employee_id', $employee)->count());
        $this->assertSame(5, DB::table('attendance_days')->where('employee_id', $employee)->where('status', 'izin')->count());
    }

    public function test_approval_is_refused_when_attendance_appeared_after_submission(): void
    {
        $employee = $this->employeeId();
        $this->store($this->payload($employee, null, '2030-05-06', '2030-05-10', ['approve_now' => false]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;

        $this->insertAttendanceDay($this->company, $employee, '2030-05-08', 'tepat_waktu');

        $this->decide($id, ['decision' => 'approve'])->assertSessionHasErrors('leave_request');

        // Semua dibatalkan: status tetap menunggu dan tidak ada penanda izin yang tertinggal
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu', 'decided_by' => null]);
        $this->assertSame(['2030-05-08' => 'tepat_waktu'], $this->attendanceByDate($employee));

        // Menolak tetap bisa
        $this->decide($id, ['decision' => 'reject', 'note' => 'Sudah hadir'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'ditolak']);
    }

    public function test_approval_is_refused_when_employee_became_inactive_but_rejection_is_allowed(): void
    {
        $employee = $this->employeeId();
        $this->store($this->payload($employee, null, '2030-05-06', '2030-05-10', ['approve_now' => false]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;

        DB::table('employees')->where('id', $employee)->update(['status' => 'nonaktif']);

        $this->decide($id, ['decision' => 'approve'])->assertSessionHasErrors('leave_request');
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu']);
        $this->assertSame([], $this->attendanceByDate($employee));

        $this->decide($id, ['decision' => 'reject', 'note' => 'Karyawan sudah nonaktif'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'ditolak']);
    }

    public function test_approval_is_refused_when_range_no_longer_has_work_days(): void
    {
        $employee = $this->employeeId();
        $this->store($this->payload($employee, null, '2030-05-06', '2030-05-07', ['approve_now' => false]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;

        $this->makeHoliday($this->company, '2030-05-06', 'Libur Baru');
        $this->makeHoliday($this->company, '2030-05-07', 'Libur Baru 2');

        $this->decide($id, ['decision' => 'approve'])->assertSessionHasErrors('leave_request');

        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu']);
        $this->assertSame([], $this->attendanceByDate($employee));
    }

    public function test_approval_corrects_absent_days_without_duplicating_rows(): void
    {
        $employee = $this->employeeId();
        $this->insertAttendanceDay($this->company, $employee, '2024-03-05', 'alpa');

        $this->store($this->payload($employee, null, '2024-03-04', '2024-03-08', ['approve_now' => false]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;
        $this->assertSame(['2024-03-05' => 'alpa'], $this->attendanceByDate($employee)); // menunggu: belum ada penanda

        $this->decide($id, ['decision' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(5, DB::table('attendance_days')->where('employee_id', $employee)->count());
        $this->assertSame(5, DB::table('attendance_days')->where('leave_request_id', $id)->count());
    }

    public function test_shift_schedule_decides_which_days_count_as_leave_days(): void
    {
        $employee = $this->employeeId();
        $shift = $this->makeShiftHours($this->company, 'Pagi');
        $this->assignSchedule($employee, $shift); // pindah dari Office ke Shift

        // Sabtu dan Selasa masuk, Senin libur (Off), Jumat tanpa isian berarti belum dijadwalkan
        $this->insertEmployeeShift($this->company, $employee, '2030-05-04', $shift->id, $this->owner->id);
        $this->insertEmployeeShift($this->company, $employee, '2030-05-06', null, $this->owner->id);
        $this->insertEmployeeShift($this->company, $employee, '2030-05-07', $shift->id, $this->owner->id);

        // Jumat, Sabtu, Minggu, Senin, Selasa
        $this->store($this->payload($employee, null, '2030-05-03', '2030-05-07'))->assertSessionHasNoErrors();

        $this->assertSame('2.0', $this->lastLeave()->total_days);
        $this->assertSame(['2030-05-04', '2030-05-07'], array_keys($this->attendanceByDate($employee)));
        $this->assertSame($shift->id, (int) DB::table('attendance_days')->where('employee_id', $employee)->where('work_date', '2030-05-04')->value('schedule_id'));
    }

    public function test_cancelled_leave_no_longer_counts_toward_the_quota(): void
    {
        $employee = $this->employeeId();

        $this->store($this->payload($employee, null, '2030-06-03', '2030-06-07'))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'kelebihan 2 hari'));
        $id = (int) $this->lastLeave()->id;

        $this->cancel($id, ['reason' => 'Batal'])->assertSessionHasNoErrors();

        // Tiga hari pada bulan yang sama tepat sebesar kuota: tanpa peringatan
        $this->store($this->payload($employee, null, '2030-06-10', '2030-06-12'))
            ->assertSessionHas('success', 'Izin berhasil dicatat dan disetujui.');
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $employee = $this->employeeId();
        $id = $this->insertLeave($this->company, $employee, $this->izin->id, '2030-05-06', '2030-05-06', 'menunggu', $this->owner->id);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('leave-requests.index'))->assertForbidden();
        $this->actingAs($user)->post(route('leave-requests.store'), $this->payload($employee, null, '2030-05-13', '2030-05-14'))->assertForbidden();
        $this->actingAs($user)->patch(route('leave-requests.decide', $id), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($user)->patch(route('leave-requests.cancel', $id), ['reason' => 'X'])->assertForbidden();
        $this->actingAs($user)->get(route('leave-requests.attachment', $id))->assertForbidden();

        $this->assertDatabaseCount('leave_requests', 1);
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu']);

        auth()->logout();
        $this->get(route('leave-requests.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_leave_request(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', active: true);
        $foreignType = $this->makeLeaveType($other, 'Milik B');
        $id = $this->insertLeave($other, $foreignEmployee, $foreignType->id, '2030-05-06', '2030-05-06', 'menunggu', $otherOwner->id);

        $this->decide($id, ['decision' => 'approve'])->assertNotFound();
        $this->cancel($id, ['reason' => 'Dibajak'])->assertNotFound();
        $this->actingAs($this->owner)->get(route('leave-requests.attachment', $id))->assertNotFound();

        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu']);
        $this->assertSame([], $this->attendanceByDate($foreignEmployee));
    }

    public function test_pdf_attachment_is_served_as_download_only_to_owner_of_same_company(): void
    {
        $employee = $this->employeeId();
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null);
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";

        $this->store($this->payload($employee, $sakit->id, '2030-05-06', '2030-05-08', [
            'attachment' => UploadedFile::fake()->createWithContent('Surat Dokter.pdf', $pdf),
        ]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;

        $response = $this->actingAs($this->owner)->get(route('leave-requests.attachment', $id))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame($pdf, $response->streamedContent());

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->actingAs($otherOwner)->get(route('leave-requests.attachment', $id))->assertNotFound();

        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');
        $this->actingAs($user)->get(route('leave-requests.attachment', $id))->assertForbidden();
    }

    public function test_image_attachment_is_shown_inline_and_missing_attachment_is_not_found(): void
    {
        $employee = $this->employeeId();
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null);

        $this->store($this->payload($employee, $sakit->id, '2030-05-06', '2030-05-06', [
            'attachment' => UploadedFile::fake()->image('surat.jpg', 600, 600),
        ]))->assertSessionHasNoErrors();
        $withImage = (int) $this->lastLeave()->id;

        $response = $this->actingAs($this->owner)->get(route('leave-requests.attachment', $withImage))->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));

        $this->store($this->payload($employee, null, '2030-05-07', '2030-05-07'))->assertSessionHasNoErrors();
        $without = (int) $this->lastLeave()->id;

        $this->actingAs($this->owner)->get(route('leave-requests.attachment', $without))->assertNotFound();
    }

    public function test_index_lists_only_own_company_pending_first_with_filters_and_options(): void
    {
        $e1 = $this->employeeId('K001');
        $e2 = $this->employeeId('K002');
        $this->insertEmployee($this->company, $this->owner, 'K003', active: false);
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null);
        $this->makeLeaveType($this->company, 'Nonaktif', 'cuti', null, active: false);
        $e1User = (int) DB::table('employees')->where('id', $e1)->value('user_id');

        $this->insertLeave($this->company, $e1, $this->izin->id, '2030-05-06', '2030-05-07', 'menunggu', $e1User);
        $this->insertLeave($this->company, $e1, $this->izin->id, '2030-05-13', '2030-05-14', 'disetujui', $this->owner->id);
        $this->insertLeave($this->company, $e2, $sakit->id, '2030-05-06', '2030-05-07', 'ditolak', $this->owner->id);
        $this->insertLeave($this->company, $e2, $this->izin->id, '2030-05-06', '2030-05-07', 'dibatalkan', $this->owner->id);
        $this->insertLeave($this->company, $e2, $sakit->id, '2030-06-03', '2030-06-03', 'disetujui', $this->owner->id);

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertLeave($other, $this->insertEmployee($other, $otherOwner, 'K001', active: true), $this->makeLeaveType($other, 'Milik B')->id, '2030-05-06', '2030-05-06', 'menunggu', $otherOwner->id);

        $this->actingAs($this->owner)->get(route('leave-requests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('leave-requests/index', false)
                ->has('leaveRequests.data', 5) // milik perusahaan lain tidak ikut
                ->where('leaveRequests.data.0.status', 'menunggu') // yang menunggu selalu paling atas
                ->where('leaveRequests.data.0.status_label', 'Menunggu')
                ->where('leaveRequests.data.0.can_decide', true)
                ->where('leaveRequests.data.0.employee.employee_code', 'K001')
                ->where('leaveRequests.data.0.leave_type.name', 'Izin')
                ->where('leaveRequests.data.0.requested_by_self', true)
                ->where('leaveRequests.data.1.start_date', '2030-06-03')
                ->where('leaveRequests.data.1.requested_by_self', false)
                ->where('leaveRequests.data.1.can_decide', false)
                ->where('leaveRequests.data.1.can_cancel', true)
                ->where('leaveRequests.data.0.attachment', null)
                ->missing('leaveRequests.data.0.company_id')
                ->missing('leaveRequests.data.0.employee.face_embedding')
                ->has('employeeOptions', 2) // karyawan nonaktif tidak jadi pilihan
                ->has('typeOptions', 2) // jenis nonaktif tidak jadi pilihan
                ->where('pendingCount', 1)
                ->where('defaults.max_span_days', 120)
                ->where('defaults.max_attachment_mb', 2)
                ->has('defaults.today'));

        $count = fn (array $query) => count($this->actingAs($this->owner)->get(route('leave-requests.index', $query))->viewData('page')['props']['leaveRequests']['data']);

        $this->assertSame(1, $count(['status' => 'menunggu']));
        $this->assertSame(2, $count(['status' => 'disetujui']));
        $this->assertSame(1, $count(['status' => 'ditolak']));
        $this->assertSame(1, $count(['status' => 'dibatalkan']));
        $this->assertSame(2, $count(['type' => $sakit->id]));
        $this->assertSame(3, $count(['search' => 'K002']));
        $this->assertSame(2, $count(['search' => 'Sakit']));
        $this->assertSame(5, $count(['status' => 'tidak-dikenal'])); // nilai asing diabaikan
    }

    public function test_attachment_url_never_exposes_the_storage_key(): void
    {
        $employee = $this->employeeId();
        $sakit = $this->makeLeaveType($this->company, 'Sakit', 'sakit', null);

        $this->store($this->payload($employee, $sakit->id, '2030-05-06', '2030-05-06', [
            'attachment' => UploadedFile::fake()->image('surat.jpg', 600, 600),
        ]))->assertSessionHasNoErrors();
        $id = (int) $this->lastLeave()->id;

        $this->actingAs($this->owner)->get(route('leave-requests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('leave-requests/index', false)
                ->where('leaveRequests.data.0.attachment.url', route('leave-requests.attachment', $id))
                ->where('leaveRequests.data.0.attachment.is_pdf', false)
                ->missing('leaveRequests.data.0.attachment.storage_key'));
    }
}
