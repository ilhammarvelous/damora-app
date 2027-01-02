<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class LeaveRequestTest extends TestCase
{
    use CreatesLeaves;
    use CreatesTenants;
    use CreatesWorkSchedules;
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
    private const SUBMIT_NOTE = 'Pengajuan Izin/Cuti dibuat';
    private const DIRECT_NOTE = 'Persetujuan langsung oleh owner perusahaan';

    private Company $company;
    private User $owner;
    private LeaveType $type;
    private WorkSchedule $schedule;
    private int $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->company = $this->createCompany('PT A');
        DB::table('companies')->where('id', $this->company->id)->update(['timezone' => 'Asia/Jakarta']);
        $this->company->refresh();
        $this->owner = $this->createOwner($this->company);
        $this->type = $this->makeLeaveType($this->company, 'Cuti Tahunan', 12);
        $this->schedule = $this->makeOffice($this->company, 'Office Hour', [1, 2, 3, 4, 5], '08:00', '16:00');
        $this->employee = $this->staff('K001');
    }

    private function staff(string $code): int
    {
        $id = $this->insertEmployee($this->company, $this->owner, $code, true);
        $this->assignSchedule($id, $this->schedule);

        return $id;
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'kind' => 'cuti', 'employee_id' => $this->employee, 'leave_type_id' => $this->type->id,
            'start_date' => '2030-04-29', 'end_date' => '2030-05-03', 'reason' => 'Liburan keluarga', // Senin sampai Jumat
        ], $override);
    }

    private function store(array $override = [])
    {
        return $this->actingAs($this->owner)->post(route('leave-requests.store'), $this->payload($override));
    }

    private function change(int $id, array $override = [])
    {
        $base = ['leave_type_id' => $this->type->id, 'start_date' => '2030-04-29', 'end_date' => '2030-05-03', 'reason' => 'Liburan keluarga'];

        return $this->actingAs($this->owner)->put(route('leave-requests.update', $id), array_merge($base, $override));
    }

    private function approve(int $id, array $body = [])
    {
        return $this->actingAs($this->owner)->post(route('leave-requests.approve', $id), $body);
    }

    private function reject(int $id, array $body = ['decision_note' => 'Tidak disetujui'])
    {
        return $this->actingAs($this->owner)->post(route('leave-requests.reject', $id), $body);
    }

    private function cancel(int $id, array $body = ['decision_note' => 'Salah input'])
    {
        return $this->actingAs($this->owner)->post(route('leave-requests.cancel', $id), $body);
    }

    private function leave(?int $id = null): object
    {
        return $id === null ? DB::table('leave_requests')->orderByDesc('id')->first() : DB::table('leave_requests')->where('id', $id)->first();
    }

    /** @return list<string> */
    private function events(int $id): array
    {
        return DB::table('leave_request_events')->where('leave_request_id', $id)->orderBy('id')->pluck('action')->all();
    }

    /** @return list<string> */
    private function leaveDays(int $employee): array
    {
        return DB::table('attendance_days')->where('employee_id', $employee)->where('status', 'izin')->orderBy('work_date')->pluck('work_date')
            ->map(fn ($date) => substr((string) $date, 0, 10))->all();
    }

    private function pdf(string $name = 'surat.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    public function test_owner_creates_a_pending_cuti_with_history_and_audit(): void
    {
        $this->store()->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_starts_with($m, 'Pengajuan cuti berhasil dibuat dan menunggu persetujuan.') && ! str_contains($m, 'Perhatian'));

        $row = $this->leave();
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertSame($this->employee, $row->employee_id);
        $this->assertSame('cuti', $row->kind);
        $this->assertSame($this->type->id, $row->leave_type_id);
        $this->assertSame('Cuti Tahunan', $row->absence_label);
        $this->assertSame(5.0, (float) $row->total_days);
        $this->assertSame('menunggu', $row->status);
        $this->assertSame('Liburan keluarga', $row->reason);
        $this->assertSame($this->owner->id, $row->requested_by);
        $this->assertNull($row->decided_by);

        $event = DB::table('leave_request_events')->first();
        $this->assertSame('submit', $event->action);
        $this->assertSame(self::SUBMIT_NOTE, $event->note);
        $this->assertSame($this->owner->id, $event->user_id);

        $this->assertDatabaseCount('attendance_days', 0); // belum tercatat sebelum disetujui
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $row->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_izin_uses_a_free_text_type_and_ignores_the_master_type(): void
    {
        $this->store(['kind' => 'izin', 'absence_label' => '  Sakit  ', 'leave_type_id' => $this->type->id, 'end_date' => '2030-04-30'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $m) => str_starts_with($m, 'Pengajuan izin berhasil dibuat'));

        $row = $this->leave();
        $this->assertSame('izin', $row->kind);
        $this->assertSame('Sakit', $row->absence_label);
        $this->assertNull($row->leave_type_id);
        $this->assertSame(2.0, (float) $row->total_days);
    }

    public function test_only_scheduled_work_days_and_not_holidays_are_counted(): void
    {
        $this->insertHoliday($this->company, '2030-05-01', 'Hari Uji');

        $this->store(['end_date' => '2030-05-05'])->assertSessionHasNoErrors(); // Senin sampai Minggu

        $this->assertSame(4.0, (float) $this->leave()->total_days);              // Senin, Selasa, Kamis, Jumat
    }

    public function test_invalid_input_is_rejected_without_leaving_anything(): void
    {
        $this->store(['kind' => null])->assertSessionHasErrors('kind');
        $this->store(['kind' => 'sakit'])->assertSessionHasErrors('kind');
        $this->store(['employee_id' => null])->assertSessionHasErrors('employee_id');
        $this->store(['leave_type_id' => null])->assertSessionHasErrors('leave_type_id');
        $this->store(['leave_type_id' => 999999])->assertSessionHasErrors('leave_type_id');
        $this->store(['kind' => 'izin', 'leave_type_id' => null, 'absence_label' => ''])->assertSessionHasErrors('absence_label');
        $this->store(['kind' => 'izin', 'leave_type_id' => null, 'absence_label' => str_repeat('a', 101)])->assertSessionHasErrors('absence_label');
        $this->store(['start_date' => '29/04/2030'])->assertSessionHasErrors('start_date');
        $this->store(['end_date' => '2030-04-28'])->assertSessionHasErrors('end_date');
        $this->store(['end_date' => '2031-05-05'])->assertSessionHasErrors('end_date');                                       // lebih dari 366 hari
        $this->store(['start_date' => '2030-05-04', 'end_date' => '2030-05-05'])->assertSessionHasErrors('start_date');       // akhir pekan saja
        $this->store(['reason' => str_repeat('a', 1001)])->assertSessionHasErrors('reason');
        $this->store(['attachment' => UploadedFile::fake()->createWithContent('palsu.pdf', 'bukan pdf')])->assertSessionHasErrors('attachment');
        $this->store(['attachment' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf')])->assertSessionHasErrors('attachment');

        $this->assertDatabaseCount('leave_requests', 0);
        $this->assertDatabaseCount('leave_request_events', 0);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_employee_and_type_must_belong_to_this_company_and_be_able_to_work(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $foreignType = $this->makeLeaveType($other, 'Milik B', 10);
        $inactive = $this->insertEmployee($this->company, $this->owner, 'K009', false);
        $unscheduled = $this->insertEmployee($this->company, $this->owner, 'K010', true);

        $this->store(['employee_id' => $foreignEmployee])->assertSessionHasErrors('employee_id');
        $this->store(['employee_id' => 999999])->assertSessionHasErrors('employee_id');
        $this->store(['employee_id' => $inactive])->assertSessionHasErrors('employee_id');
        $this->store(['leave_type_id' => $foreignType->id])->assertSessionHasErrors('leave_type_id');
        $this->store(['employee_id' => $unscheduled])->assertSessionHasErrors('start_date');                                    // tanpa jam kerja tidak punya hari kerja

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_overlapping_active_requests_are_rejected_but_inactive_ones_are_not(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $first = (int) $this->leave()->id;

        $this->store(['start_date' => '2030-05-02', 'end_date' => '2030-05-06'])->assertSessionHasErrors('start_date');
        $this->store(['kind' => 'izin', 'leave_type_id' => null, 'absence_label' => 'Sakit', 'start_date' => '2030-05-03', 'end_date' => '2030-05-03'])->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('leave_requests', 1);

        $this->store(['start_date' => '2030-05-06', 'end_date' => '2030-05-07'])->assertSessionHasNoErrors();                  // menempel setelahnya
        $this->store(['employee_id' => $this->staff('K002')])->assertSessionHasNoErrors();                                      // karyawan lain, tanggal sama

        $this->reject($first)->assertSessionHasNoErrors();
        $this->store()->assertSessionHasNoErrors();                                                                             // yang ditolak tidak menghalangi

        $this->assertDatabaseCount('leave_requests', 4);
    }

    public function test_warnings_never_block_a_request(): void
    {
        // Melebihi batas jenis cuti
        $short = $this->makeLeaveType($this->company, 'Cuti Pendek', 3);
        $this->store(['leave_type_id' => $short->id])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Perhatian') && str_contains($m, 'melebihi batas jenis "Cuti Pendek" (3 hari)'));
        $this->assertDatabaseCount('leave_requests', 1);

        // Melebihi hak cuti tahunan karyawan: tetap diterima, kelebihannya menjadi cuti tambahan
        DB::table('employees')->where('id', $this->employee)->update(['annual_leave_days' => 2]);
        $this->store(['start_date' => '2030-05-06', 'end_date' => '2030-05-10'])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Melebihi hak cuti tahun 2030') && str_contains($m, 'hak 2 hari') && str_contains($m, 'Sisa cuti menjadi -3 hari'));
        $this->assertDatabaseCount('leave_requests', 2);

        // Izin melebihi kuota bulanan (3 hari): tetap diterima dengan informasi pemotongan gaji
        $other = $this->staff('K002');
        $this->store(['employee_id' => $other, 'kind' => 'izin', 'leave_type_id' => null, 'absence_label' => 'Sakit', 'start_date' => '2030-05-06', 'end_date' => '2030-05-10'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Perhatian') && str_contains($m, 'melebihi kuota 3 hari') && str_contains($m, 'dipotong saat penggajian'));

        DB::table('companies')->where('id', $this->company->id)->update(['monthly_izin_quota_days' => null]);
        $third = $this->staff('K003');
        $this->store(['employee_id' => $third, 'kind' => 'izin', 'leave_type_id' => null, 'absence_label' => 'Sakit', 'start_date' => '2030-05-06', 'end_date' => '2030-05-10'])
            ->assertSessionHas('success', fn (string $m) => ! str_contains($m, 'Perhatian'));
    }

    public function test_attachment_is_stored_with_retention_and_images_are_reencoded(): void
    {
        $this->store(['attachment' => $this->pdf()])->assertSessionHasNoErrors();

        $file = DB::table('files')->where('id', $this->leave()->attachment_file_id)->first();
        $this->assertSame('leave_attachment', $file->purpose);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertSame('2031-05-03', substr((string) $file->retain_until, 0, 10)); // 12 bulan setelah hari terakhir
        Storage::disk('local')->assertExists($file->storage_key);

        $this->store(['employee_id' => $this->staff('K002'), 'attachment' => UploadedFile::fake()->image('foto.png', 600, 600)])->assertSessionHasNoErrors();
        $this->assertSame('image/jpeg', DB::table('files')->where('id', $this->leave()->attachment_file_id)->value('mime_type'));

        // Pengajuan yang gagal karena bertumpuk tidak meninggalkan berkas
        $before = count(Storage::disk('local')->allFiles());
        $this->store(['attachment' => $this->pdf('lagi.pdf')])->assertSessionHasErrors('start_date');
        $this->assertCount($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('files', 2);
    }

    public function test_approval_marks_attendance_and_logs_the_history(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;

        $this->approve($id)->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_starts_with($m, 'Pengajuan disetujui dan hari izin tercatat di kehadiran.'));

        $row = $this->leave($id);
        $this->assertSame('disetujui', $row->status);
        $this->assertSame($this->owner->id, $row->decided_by);
        $this->assertNotNull($row->decided_at);
        $this->assertNull($row->decision_note);

        $this->assertSame(['2030-04-29', '2030-04-30', '2030-05-01', '2030-05-02', '2030-05-03'], $this->leaveDays($this->employee));
        $day = DB::table('attendance_days')->where('employee_id', $this->employee)->first();
        $this->assertSame($id, $day->leave_request_id);
        $this->assertSame($this->schedule->id, $day->schedule_id);

        $this->assertSame(['submit', 'approved'], $this->events($id));
        $this->assertSame(self::DIRECT_NOTE, DB::table('leave_request_events')->where('action', 'approved')->value('note'));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $id, 'action' => 'setujui']);

        // Sudah diputuskan: tidak bisa diputuskan lagi
        $this->approve($id)->assertSessionHasErrors('leave_request');
        $this->reject($id)->assertSessionHasErrors('leave_request');
        $this->assertSame('disetujui', $this->leave($id)->status);

        // Catatan dari owner dipakai sebagai catatan riwayat
        $second = $this->staff('K002');
        $this->store(['employee_id' => $second])->assertSessionHasNoErrors();
        $this->approve((int) $this->leave()->id, ['decision_note' => 'Silakan'])->assertSessionHasNoErrors();
        $this->assertSame('Silakan', $this->leave()->decision_note);
        $this->assertSame('Silakan', DB::table('leave_request_events')->where('action', 'approved')->orderByDesc('id')->value('note'));
    }

    public function test_approval_recalculates_days_and_checks_attendance_state(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;
        $this->assertSame(5.0, (float) $this->leave($id)->total_days);

        $this->insertHoliday($this->company, '2030-05-01', 'Libur Baru'); // berubah sejak pengajuan dibuat
        DB::table('attendance_days')->insert(['company_id' => $this->company->id, 'employee_id' => $this->employee, 'work_date' => '2030-05-02', 'status' => 'tepat_waktu', 'late_minutes' => 0]);

        $this->approve($id)->assertSessionHasErrors('leave_request');                                   // sudah ada kehadiran
        $this->assertSame('menunggu', $this->leave($id)->status);

        DB::table('attendance_days')->where('work_date', '2030-05-02')->update(['status' => 'alpa']);   // baris alpa boleh dikoreksi
        $this->approve($id)->assertSessionHasNoErrors();

        $this->assertSame(4.0, (float) $this->leave($id)->total_days);
        $this->assertSame(['2030-04-29', '2030-04-30', '2030-05-02', '2030-05-03'], $this->leaveDays($this->employee));
        $this->assertSame(1, DB::table('attendance_days')->where('work_date', '2030-05-02')->count());
    }

    public function test_approval_is_refused_when_the_employee_is_inactive_or_has_no_work_days_left(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;

        DB::table('employees')->where('id', $this->employee)->update(['status' => 'nonaktif']);
        $this->approve($id)->assertSessionHasErrors('leave_request');
        $this->assertSame('menunggu', $this->leave($id)->status);

        DB::table('employees')->where('id', $this->employee)->update(['status' => 'aktif']);
        foreach (['2030-04-29', '2030-04-30', '2030-05-01', '2030-05-02', '2030-05-03'] as $date) {
            $this->insertHoliday($this->company, $date, 'Libur '.$date);
        }
        $this->approve($id)->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('attendance_days', 0);

        DB::table('employees')->where('id', $this->employee)->update(['status' => 'nonaktif']);
        $this->reject($id)->assertSessionHasNoErrors();                                                  // menolak tetap boleh
        $this->assertSame('ditolak', $this->leave($id)->status);
    }

    public function test_approving_a_cuti_above_the_entitlement_is_allowed_with_a_warning(): void
    {
        DB::table('employees')->where('id', $this->employee)->update(['annual_leave_days' => 2]);
        $this->store()->assertSessionHasNoErrors();

        $this->approve((int) $this->leave()->id)->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, 'Perhatian') && str_contains($m, 'Sisa cuti menjadi -3 hari'));

        $this->assertSame('disetujui', $this->leave()->status);
        $this->assertCount(5, $this->leaveDays($this->employee));
    }

    public function test_rejection_needs_a_reason_and_leaves_attendance_untouched(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;

        $this->reject($id, [])->assertSessionHasErrors('decision_note');
        $this->reject($id, ['decision_note' => str_repeat('a', 501)])->assertSessionHasErrors('decision_note');
        $this->assertSame('menunggu', $this->leave($id)->status);

        $this->reject($id, ['decision_note' => 'Jadwal padat'])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan ditolak.');

        $row = $this->leave($id);
        $this->assertSame('ditolak', $row->status);
        $this->assertSame('Jadwal padat', $row->decision_note);
        $this->assertSame($this->owner->id, $row->decided_by);
        $this->assertSame(['submit', 'rejected'], $this->events($id));
        $this->assertDatabaseCount('attendance_days', 0);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $id, 'action' => 'tolak']);
    }

    public function test_cancelling_an_approved_request_clears_future_days_and_turns_past_days_absent(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $future = (int) $this->leave()->id;
        $this->approve($future)->assertSessionHasNoErrors();

        $this->cancel($future, [])->assertSessionHasErrors('decision_note');
        $this->cancel($future)->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengajuan dibatalkan dan hari izin dihapus dari kehadiran.');

        $row = $this->leave($future);
        $this->assertSame('dibatalkan', $row->status);
        $this->assertSame('Salah input', $row->decision_note);
        $this->assertSame(['submit', 'approved', 'cancelled'], $this->events($future));
        $this->assertDatabaseCount('attendance_days', 0);                       // semua hari belum tiba: dihapus
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $future, 'action' => 'batalkan']);

        $this->cancel($future)->assertSessionHasErrors('leave_request');       // sudah dibatalkan
        $this->store(['start_date' => '2030-05-06', 'end_date' => '2030-05-06'])->assertSessionHasNoErrors();
        $this->cancel((int) $this->leave()->id)->assertSessionHasErrors('leave_request'); // yang masih diajukan tidak bisa dibatalkan

        // Hari yang sudah lewat menjadi alpa
        $this->store(['start_date' => '2026-01-05', 'end_date' => '2026-01-07'])->assertSessionHasNoErrors();
        $past = (int) $this->leave()->id;
        $this->approve($past)->assertSessionHasNoErrors();
        $this->cancel($past)->assertSessionHasNoErrors();

        $days = DB::table('attendance_days')->whereIn('work_date', ['2026-01-05', '2026-01-06', '2026-01-07'])->get();
        $this->assertCount(3, $days);
        $this->assertSame(['alpa'], $days->pluck('status')->unique()->all());
        $this->assertSame([null], $days->pluck('leave_request_id')->unique()->all());
    }

    public function test_pending_request_can_be_changed_with_history_and_audit(): void
    {
        $short = $this->makeLeaveType($this->company, 'Cuti Penting', 5);
        $this->store()->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;

        $this->change($id)->assertRedirect()->assertSessionHasNoErrors();                // tanpa perubahan
        $this->assertSame(['submit'], $this->events($id));
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $id, 'action' => 'ubah']);

        $this->change($id, ['leave_type_id' => $short->id, 'start_date' => '2030-05-06', 'end_date' => '2030-05-08', 'reason' => 'Berubah rencana'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan berhasil diperbarui.');

        $row = $this->leave($id);
        $this->assertSame($short->id, $row->leave_type_id);
        $this->assertSame('Cuti Penting', $row->absence_label);
        $this->assertSame('2030-05-06', substr((string) $row->start_date, 0, 10));
        $this->assertSame(3.0, (float) $row->total_days);
        $this->assertSame('Berubah rencana', $row->reason);
        $this->assertSame(['submit', 'updated'], $this->events($id));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $id, 'action' => 'ubah']);

        // Karyawan dan jenis pengajuan tidak bisa diganti lewat input
        $other = $this->staff('K002');
        $this->change($id, ['start_date' => '2030-05-06', 'end_date' => '2030-05-08', 'employee_id' => $other, 'kind' => 'izin', 'leave_type_id' => $short->id])->assertSessionHasNoErrors();
        $row = $this->leave($id);
        $this->assertSame($this->employee, $row->employee_id);
        $this->assertSame('cuti', $row->kind);

        // Validasi yang sama dengan pembuatan
        $this->change($id, ['end_date' => '2030-04-01'])->assertSessionHasErrors('end_date');
        $this->change($id, ['leave_type_id' => null])->assertSessionHasErrors('leave_type_id');
        $this->change($id, ['start_date' => '2030-05-04', 'end_date' => '2030-05-05'])->assertSessionHasErrors('start_date');
    }

    public function test_update_ignores_itself_for_overlap_but_not_other_requests_and_only_pending_can_change(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $first = (int) $this->leave()->id;
        $this->store(['start_date' => '2030-05-06', 'end_date' => '2030-05-07'])->assertSessionHasNoErrors();
        $second = (int) $this->leave()->id;

        $this->change($first, ['end_date' => '2030-05-02'])->assertSessionHasNoErrors();                           // memendek: bertumpuk dengan dirinya sendiri bukan masalah
        $this->change($first, ['end_date' => '2030-05-06'])->assertSessionHasErrors('start_date');                  // menabrak pengajuan lain

        $this->approve($second)->assertSessionHasNoErrors();
        $this->change($second, ['reason' => 'Ubah setelah disetujui', 'start_date' => '2030-05-13', 'end_date' => '2030-05-14'])->assertSessionHasErrors('leave_request');
        $this->assertNotSame('Ubah setelah disetujui', $this->leave($second)->reason);
    }

    public function test_izin_label_and_attachment_can_be_replaced_and_removed(): void
    {
        $this->store(['kind' => 'izin', 'leave_type_id' => null, 'absence_label' => 'Sakit', 'attachment' => $this->pdf()])->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;
        $old = DB::table('files')->first();

        $this->change($id, ['leave_type_id' => null, 'absence_label' => 'Keperluan Keluarga', 'attachment' => UploadedFile::fake()->image('baru.jpg', 600, 600)])->assertSessionHasNoErrors();

        $this->assertSame('Keperluan Keluarga', $this->leave($id)->absence_label);
        $this->assertDatabaseMissing('files', ['id' => $old->id]);
        Storage::disk('local')->assertMissing($old->storage_key);
        $this->assertDatabaseCount('files', 1);

        $this->change($id, ['leave_type_id' => null, 'absence_label' => 'Keperluan Keluarga', 'remove_attachment' => 1])->assertSessionHasNoErrors();
        $this->assertNull($this->leave($id)->attachment_file_id);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->change($id, ['leave_type_id' => null, 'absence_label' => ''])->assertSessionHasErrors('absence_label');
    }

    public function test_only_pending_requests_can_be_deleted_and_the_attachment_goes_with_them(): void
    {
        $this->store(['attachment' => $this->pdf()])->assertSessionHasNoErrors();
        $pending = $this->leave();
        $key = DB::table('files')->where('id', $pending->attachment_file_id)->value('storage_key');

        $this->actingAs($this->owner)->delete(route('leave-requests.destroy', $pending->id))->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan dihapus.');

        $this->assertDatabaseMissing('leave_requests', ['id' => $pending->id]);
        $this->assertDatabaseCount('leave_request_events', 0);
        $this->assertDatabaseCount('files', 0);
        Storage::disk('local')->assertMissing($key);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveRequest', 'entity_id' => $pending->id, 'action' => 'hapus']);

        $this->store()->assertSessionHasNoErrors();
        $approved = (int) $this->leave()->id;
        $this->approve($approved)->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->delete(route('leave-requests.destroy', $approved))->assertSessionHasErrors('leave_request');
        $this->assertDatabaseHas('leave_requests', ['id' => $approved]);
    }

    public function test_show_returns_the_detail_and_the_approval_history(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;

        $this->actingAs($this->owner)->getJson(route('leave-requests.show', $id))->assertOk()
            ->assertJsonPath('leave.kind', 'cuti')
            ->assertJsonPath('leave.kind_label', 'Cuti')
            ->assertJsonPath('leave.status_label', 'Diajukan')
            ->assertJsonPath('leave.employee.employee_code', 'K001')
            ->assertJsonPath('leave.absence_label', 'Cuti Tahunan')
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.action', 'submit')
            ->assertJsonPath('events.0.action_label', 'Submit')
            ->assertJsonPath('events.0.note', self::SUBMIT_NOTE)
            ->assertJsonPath('events.0.by', $this->owner->email);

        $this->approve($id)->assertSessionHasNoErrors();

        $json = $this->actingAs($this->owner)->getJson(route('leave-requests.show', $id))->assertOk()
            ->assertJsonPath('leave.status', 'disetujui')
            ->assertJsonPath('leave.can_cancel', true)
            ->assertJsonPath('leave.can_edit', false)
            ->assertJsonCount(2, 'events')
            ->assertJsonPath('events.1.action_label', 'Approved')
            ->assertJsonPath('events.1.note', self::DIRECT_NOTE)
            ->json();

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $json['events'][1]['at']);
    }

    public function test_index_has_tabs_counts_search_and_sortable_columns(): void
    {
        $k2 = $this->staff('K002');
        $k3 = $this->staff('K003');
        $a = $this->insertLeave($this->company, $k2, $this->type->id, '2030-05-06', '2030-05-08');
        $b = $this->insertLeave($this->company, $this->employee, 0, '2030-05-13', '2030-05-14', 'menunggu', null, 'izin', 'Sakit');
        $c = $this->insertLeave($this->company, $k3, $this->type->id, '2030-05-20', '2030-05-21', 'disetujui');
        $d = $this->insertLeave($this->company, $this->employee, 0, '2030-06-03', '2030-06-03', 'ditolak', null, 'izin', 'Urusan');
        $e = $this->insertLeave($this->company, $k2, $this->type->id, '2030-06-10', '2030-06-10', 'dibatalkan');

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertLeave($other, $this->insertEmployee($other, $otherOwner, 'K001', true), $this->makeLeaveType($other, 'Milik B', 5)->id, '2030-05-06', '2030-05-06', 'menunggu', $otherOwner->id);

        $props = fn (array $query = []) => $this->actingAs($this->owner)->get(route('leave-requests.index', $query))->viewData('page')['props'];
        $ids = fn (array $query = []) => collect($props($query)['records']['data'])->pluck('id')->all();

        $this->assertSame([$b, $a], $ids());                                                         // bawaan: tab Diajukan, tanggal mulai terbaru
        $this->assertSame([$c], $ids(['tab' => 'disetujui']));
        $this->assertSame([$e, $d], $ids(['tab' => 'ditolak']));                                      // ditolak dan dibatalkan
        $this->assertSame([$b, $a], $ids(['tab' => 'tidak-dikenal']));
        $this->assertSame(['menunggu' => 2, 'disetujui' => 1, 'ditolak' => 2], $props()['counts']);

        $this->assertSame([$b, $a], $ids(['sort' => 'employee', 'dir' => 'asc']));                    // K001 sebelum K002
        $this->assertSame([$a, $b], $ids(['sort' => 'employee', 'dir' => 'desc']));
        $this->assertSame([$a, $b], $ids(['sort' => 'kind', 'dir' => 'asc']));                        // cuti sebelum izin
        $this->assertSame([$b, $a], $ids(['sort' => 'label', 'dir' => 'desc']));
        $this->assertSame([$a, $b], $ids(['sort' => 'start_date', 'dir' => 'asc']));
        $this->assertSame([$b, $a], $ids(['sort' => 'bukan-kolom', 'dir' => 'sideways']));            // nilai asing kembali ke bawaan

        $this->assertSame([$b], $ids(['search' => 'sakit']));
        $this->assertSame([$a], $ids(['search' => 'k002']));
        $this->assertSame([$c], $ids(['tab' => 'disetujui', 'search' => 'Karyawan K003']));
        $this->assertSame(['menunggu' => 1, 'disetujui' => 0, 'ditolak' => 0], $props(['search' => 'sakit'])['counts']);

        $first = $props()['records']['data'][0];
        $this->assertSame(['Izin', 'Diajukan', true, true, true, false], [$first['kind_label'], $first['status_label'], $first['can_decide'], $first['can_edit'], $first['can_delete'], $first['can_cancel']]);
        $approved = $props(['tab' => 'disetujui'])['records']['data'][0];
        $this->assertSame([false, false, false, true], [$approved['can_decide'], $approved['can_edit'], $approved['can_delete'], $approved['can_cancel']]);

        $p = $props();
        $this->assertSame(['start_date', 'desc', 10], [$p['filters']['sort'], $p['filters']['dir'], $p['filters']['per_page']]);
        $this->assertSame(10, $props(['per_page' => 7])['filters']['per_page']);
        $this->assertCount(3, $p['options']['employees']);
        $this->assertEquals(
            [['id' => $this->type->id, 'name' => 'Cuti Tahunan', 'days' => 12]],
            collect($p['options']['leave_types'])->map(fn (array $row) => [
                'id' => $row['id'], 'name' => $row['name'], 'days' => $row['days'],
            ])->all(),
        );
        // $this->assertCount(3, $p['options']['employees']);
        // $this->assertSame([['id' => $this->type->id, 'name' => 'Cuti Tahunan', 'days' => 12]], collect($p['options']['leave_types'])->map->only(['id', 'name', 'days'])->all());
    }

    public function test_attachment_is_served_only_to_the_owner_of_the_same_company(): void
    {
        $this->store(['attachment' => $this->pdf()])->assertSessionHasNoErrors();
        $withPdf = (int) $this->leave()->id;
        $this->store(['employee_id' => $this->staff('K002'), 'attachment' => UploadedFile::fake()->image('foto.png', 600, 600)])->assertSessionHasNoErrors();
        $withImage = (int) $this->leave()->id;
        $this->store(['employee_id' => $this->staff('K003')])->assertSessionHasNoErrors();
        $none = (int) $this->leave()->id;

        $pdf = $this->actingAs($this->owner)->get(route('leave-requests.attachment', $withPdf))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $pdf->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $pdf->headers->get('Cache-Control'));

        $image = $this->actingAs($this->owner)->get(route('leave-requests.attachment', $withImage))->assertOk();
        $this->assertSame('image/jpeg', $image->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $image->headers->get('Content-Disposition'));

        $this->actingAs($this->owner)->get(route('leave-requests.attachment', $none))->assertNotFound();

        $other = $this->createCompany('PT B');
        $this->actingAs($this->createOwner($other, 'owner@b.test'))->get(route('leave-requests.attachment', $withPdf))->assertNotFound();
    }

    public function test_employee_role_guest_and_other_company_cannot_use_the_endpoints(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $id = (int) $this->leave()->id;
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('leave-requests.index'))->assertForbidden();
        $this->actingAs($user)->post(route('leave-requests.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->getJson(route('leave-requests.show', $id))->assertForbidden();
        $this->actingAs($user)->put(route('leave-requests.update', $id), $this->payload())->assertForbidden();
        $this->actingAs($user)->post(route('leave-requests.approve', $id))->assertForbidden();
        $this->actingAs($user)->post(route('leave-requests.reject', $id), ['decision_note' => 'x'])->assertForbidden();
        $this->actingAs($user)->post(route('leave-requests.cancel', $id), ['decision_note' => 'x'])->assertForbidden();
        $this->actingAs($user)->delete(route('leave-requests.destroy', $id))->assertForbidden();
        $this->actingAs($user)->get(route('leave-requests.attachment', $id))->assertForbidden();
        $this->assertSame('menunggu', $this->leave($id)->status);

        auth()->logout();
        $this->get(route('leave-requests.index'))->assertRedirect();

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->actingAs($otherOwner)->getJson(route('leave-requests.show', $id))->assertNotFound();
        $this->actingAs($otherOwner)->put(route('leave-requests.update', $id), $this->payload())->assertNotFound();
        $this->actingAs($otherOwner)->post(route('leave-requests.approve', $id))->assertNotFound();
        $this->actingAs($otherOwner)->post(route('leave-requests.reject', $id), ['decision_note' => 'x'])->assertNotFound();
        $this->actingAs($otherOwner)->post(route('leave-requests.cancel', $id), ['decision_note' => 'x'])->assertNotFound();
        $this->actingAs($otherOwner)->delete(route('leave-requests.destroy', $id))->assertNotFound();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'menunggu']);
    }
}
