<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesEmployeeReferences;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class OvertimeRecordTest extends TestCase
{
    use CreatesEmployeeReferences;
    use CreatesLocations;
    use CreatesTenants;
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
    private const TZ = 'Asia/Jakarta';

    private Company $company;
    private User $owner;
    private int $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->company = $this->createCompany('PT A');
        DB::table('companies')->where('id', $this->company->id)->update(['timezone' => self::TZ]);
        $this->company->refresh();
        $this->owner = $this->createOwner($this->company);
        $this->employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
    }

    // Waktu lokal Jakarta (Y-m-d\TH:i) menjadi instan UTC "Y-m-d H:i"
    private function utc(string $local): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $local, self::TZ)->utc()->format('Y-m-d H:i');
    }

    private function stored(object $row, string $column): string
    {
        return CarbonImmutable::parse($row->{$column})->utc()->format('Y-m-d H:i');
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'employee_id' => $this->employee,
            'starts_at' => '2030-05-01T18:00',
            'ends_at' => '2030-05-01T21:30',
            'reason' => 'Menyelesaikan laporan bulanan',
        ], $override);
    }

    private function store(array $override = [])
    {
        return $this->actingAs($this->owner)->post(route('overtime.store'), $this->payload($override));
    }

    private function pdf(string $name = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    private function row(?int $id = null): object
    {
        return $id === null ? DB::table('overtime_records')->orderByDesc('id')->first() : DB::table('overtime_records')->where('id', $id)->first();
    }

    private function insertOvertime(int $employeeId, string $start, string $end, string $status = 'menunggu', string $reason = 'Lembur uji', ?Company $company = null, ?int $userId = null): int
    {
        $s = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $start, self::TZ)->utc();
        $e = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $end, self::TZ)->utc();
        $decided = $status !== 'menunggu';
        $userId ??= $this->owner->id;

        return DB::table('overtime_records')->insertGetId([
            'company_id' => ($company ?? $this->company)->id,
            'employee_id' => $employeeId,
            'starts_at' => $s->format('Y-m-d H:i:sP'),
            'ends_at' => $e->format('Y-m-d H:i:sP'),
            'duration_minutes' => (int) $s->diffInMinutes($e),
            'reason' => $reason,
            'status' => $status,
            'requested_by' => $userId,
            'decided_by' => $decided ? $userId : null,
            'decided_at' => $decided ? now() : null,
        ]);
    }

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

    public function test_owner_creates_a_pending_request_with_exact_duration_and_audit(): void
    {
        $this->store(['reason' => '  Menyelesaikan laporan bulanan  '])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengajuan lembur berhasil ditambahkan dan menunggu persetujuan.');

        $row = $this->row();
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertSame($this->employee, $row->employee_id);
        $this->assertSame('menunggu', $row->status);
        $this->assertSame($this->owner->id, $row->requested_by);
        $this->assertNull($row->decided_by);
        $this->assertSame('Menyelesaikan laporan bulanan', $row->reason);
        $this->assertSame(210, (int) $row->duration_minutes);                       // 3 jam 30 menit
        $this->assertSame($this->utc('2030-05-01T18:00'), $this->stored($row, 'starts_at'));
        $this->assertSame('2030-05-01 11:00', $this->stored($row, 'starts_at'));    // 18:00 WIB = 11:00 UTC
        $this->assertSame('2030-05-01 14:30', $this->stored($row, 'ends_at'));
        $this->assertNull($row->attachment_file_id);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRecord', 'entity_id' => $row->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_duration_is_exact_to_the_minute_and_can_cross_midnight_up_to_24_hours(): void
    {
        $this->store(['starts_at' => '2030-05-01T18:00', 'ends_at' => '2030-05-01T18:07'])->assertSessionHasNoErrors();
        $this->assertSame(7, (int) $this->row()->duration_minutes); // tanpa pembulatan

        $this->store(['starts_at' => '2030-05-02T22:00', 'ends_at' => '2030-05-03T06:00'])->assertSessionHasNoErrors();
        $this->assertSame(480, (int) $this->row()->duration_minutes);

        $other = $this->insertEmployee($this->company, $this->owner, 'K002', true);
        $this->store(['employee_id' => $other, 'starts_at' => '2030-05-03T08:00', 'ends_at' => '2030-05-04T08:00'])->assertSessionHasNoErrors();
        $this->assertSame(1440, (int) $this->row()->duration_minutes); // tepat 24 jam diperbolehkan
    }

    public function test_invalid_input_is_rejected_without_leaving_anything(): void
    {
        $this->store(['employee_id' => null])->assertSessionHasErrors('employee_id');
        $this->store(['employee_id' => 'abc'])->assertSessionHasErrors('employee_id');
        $this->store(['starts_at' => ''])->assertSessionHasErrors('starts_at');
        $this->store(['starts_at' => '01/05/2030 18:00'])->assertSessionHasErrors('starts_at');
        $this->store(['ends_at' => '2030-02-30T10:00'])->assertSessionHasErrors('ends_at');
        $this->store(['ends_at' => '2030-05-01T17:00'])->assertSessionHasErrors('ends_at');                                         // sebelum waktu mulai
        $this->store(['ends_at' => '2030-05-01T18:00'])->assertSessionHasErrors('ends_at');                                         // sama dengan waktu mulai
        $this->store(['starts_at' => '2030-05-01T08:00', 'ends_at' => '2030-05-02T08:01'])->assertSessionHasErrors('ends_at');      // lebih dari 24 jam
        $this->store(['starts_at' => '1999-12-31T23:00', 'ends_at' => '2000-01-01T01:00'])->assertSessionHasErrors('starts_at');
        $this->store(['starts_at' => '2099-12-31T23:00', 'ends_at' => '2100-01-01T01:00'])->assertSessionHasErrors('ends_at');
        $this->store(['reason' => ''])->assertSessionHasErrors('reason');
        $this->store(['reason' => '   '])->assertSessionHasErrors('reason');
        $this->store(['reason' => str_repeat('a', 1001)])->assertSessionHasErrors('reason');
        $this->store(['attachment' => UploadedFile::fake()->createWithContent('palsu.pdf', 'ini bukan pdf')])->assertSessionHasErrors('attachment');
        $this->store(['attachment' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf')])->assertSessionHasErrors('attachment');

        $this->assertDatabaseCount('overtime_records', 0);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_employee_must_be_active_in_this_company_and_employed_on_that_date(): void
    {
        $other = $this->createCompany('PT B');
        $foreign = $this->insertEmployee($other, $this->createOwner($other, 'owner@b.test'), 'K001', true);
        $inactive = $this->insertEmployee($this->company, $this->owner, 'K009', false);

        $this->store(['employee_id' => $foreign])->assertSessionHasErrors('employee_id');
        $this->store(['employee_id' => $inactive])->assertSessionHasErrors('employee_id');
        $this->store(['employee_id' => 999999])->assertSessionHasErrors('employee_id');

        // Karyawan mulai bekerja 2020-01-01
        $this->store(['starts_at' => '2019-12-31T18:00', 'ends_at' => '2019-12-31T20:00'])->assertSessionHasErrors('starts_at');

        DB::table('employees')->where('id', $this->employee)->update(['end_date' => '2030-04-30']);
        $this->store()->assertSessionHasErrors('starts_at');                                   // setelah karyawan berhenti
        $this->store(['starts_at' => '2030-04-30T18:00', 'ends_at' => '2030-04-30T20:00'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('overtime_records', 1);
    }

    public function test_company_status_and_decision_fields_from_input_are_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->store(['company_id' => $other->id, 'status' => 'disetujui', 'decided_by' => $this->owner->id, 'requested_by' => 999, 'duration_minutes' => 1])
            ->assertSessionHasNoErrors();

        $row = $this->row();
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertSame('menunggu', $row->status);
        $this->assertNull($row->decided_by);
        $this->assertSame($this->owner->id, $row->requested_by);
        $this->assertSame(210, (int) $row->duration_minutes);
    }

    public function test_overlapping_active_requests_are_rejected_but_adjacent_and_rejected_ones_are_not(): void
    {
        $this->store()->assertSessionHasNoErrors(); // 18:00 sampai 21:30
        $first = (int) $this->row()->id;

        $this->store(['starts_at' => '2030-05-01T20:00', 'ends_at' => '2030-05-01T22:00'])->assertSessionHasErrors('starts_at');
        $this->store(['starts_at' => '2030-05-01T19:00', 'ends_at' => '2030-05-01T20:00'])->assertSessionHasErrors('starts_at'); // di dalamnya
        $this->store(['starts_at' => '2030-05-01T17:00', 'ends_at' => '2030-05-01T23:00'])->assertSessionHasErrors('starts_at'); // melingkupinya
        $this->assertDatabaseCount('overtime_records', 1);

        $this->store(['starts_at' => '2030-05-01T21:30', 'ends_at' => '2030-05-01T23:00'])->assertSessionHasNoErrors(); // menempel setelahnya
        $this->store(['starts_at' => '2030-05-01T16:00', 'ends_at' => '2030-05-01T18:00'])->assertSessionHasNoErrors(); // menempel sebelumnya

        $other = $this->insertEmployee($this->company, $this->owner, 'K002', true);
        $this->store(['employee_id' => $other])->assertSessionHasNoErrors();                                            // karyawan lain, waktu sama

        DB::table('overtime_records')->where('id', $first)->update(['status' => 'ditolak', 'decided_by' => $this->owner->id, 'decided_at' => now()]);
        $this->store(['starts_at' => '2030-05-01T19:00', 'ends_at' => '2030-05-01T20:00'])->assertSessionHasNoErrors(); // lembur ditolak tidak menghalangi

        $this->assertDatabaseCount('overtime_records', 5);
    }

    public function test_attachment_is_stored_with_retention_and_images_are_reencoded(): void
    {
        $this->store(['attachment' => $this->pdf()])->assertSessionHasNoErrors();

        $pdf = $this->row();
        $file = DB::table('files')->where('id', $pdf->attachment_file_id)->first();
        $this->assertSame('overtime_attachment', $file->purpose);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertSame('2031-05-01', substr((string) $file->retain_until, 0, 10)); // 12 bulan setelah hari lembur
        Storage::disk('local')->assertExists($file->storage_key);

        $this->store(['starts_at' => '2030-05-02T18:00', 'ends_at' => '2030-05-02T20:00', 'attachment' => UploadedFile::fake()->image('bukti.png', 600, 600)])
            ->assertSessionHasNoErrors();
        $image = DB::table('files')->where('id', $this->row()->attachment_file_id)->first();
        $this->assertSame('image/jpeg', $image->mime_type);

        // Pengajuan yang gagal karena bertumpuk tidak meninggalkan berkas
        $before = count(Storage::disk('local')->allFiles());
        $this->store(['attachment' => $this->pdf('lagi.pdf')])->assertSessionHasErrors('starts_at');
        $this->assertCount($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('files', 2);
    }

    public function test_owner_approves_once_and_the_decision_is_audited(): void
    {
        $id = $this->insertOvertime($this->employee, '2030-05-01T18:00', '2030-05-01T20:00');

        $this->actingAs($this->owner)->post(route('overtime.approve', $id), ['decision_note' => 'Silakan'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan lembur disetujui.');

        $row = $this->row($id);
        $this->assertSame('disetujui', $row->status);
        $this->assertSame($this->owner->id, $row->decided_by);
        $this->assertNotNull($row->decided_at);
        $this->assertSame('Silakan', $row->decision_note);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRecord', 'entity_id' => $id, 'action' => 'setujui', 'actor_user_id' => $this->owner->id]);

        // Sudah diputuskan: tidak bisa diputuskan lagi
        $this->actingAs($this->owner)->post(route('overtime.approve', $id))->assertSessionHasErrors('overtime');
        $this->actingAs($this->owner)->post(route('overtime.reject', $id), ['decision_note' => 'Terlambat'])->assertSessionHasErrors('overtime');
        $this->assertSame('disetujui', $this->row($id)->status);

        // Catatan boleh kosong saat menyetujui
        $second = $this->insertOvertime($this->employee, '2030-05-02T18:00', '2030-05-02T20:00');
        $this->actingAs($this->owner)->post(route('overtime.approve', $second))->assertSessionHasNoErrors();
        $this->assertNull($this->row($second)->decision_note);
    }

    public function test_rejecting_needs_a_reason_and_frees_the_time_slot(): void
    {
        $id = $this->insertOvertime($this->employee, '2030-05-01T18:00', '2030-05-01T20:00');

        $this->actingAs($this->owner)->post(route('overtime.reject', $id))->assertSessionHasErrors('decision_note');
        $this->actingAs($this->owner)->post(route('overtime.reject', $id), ['decision_note' => str_repeat('a', 501)])->assertSessionHasErrors('decision_note');
        $this->assertSame('menunggu', $this->row($id)->status);

        $this->actingAs($this->owner)->post(route('overtime.reject', $id), ['decision_note' => 'Tidak ada permintaan kerja'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Pengajuan lembur ditolak.');

        $row = $this->row($id);
        $this->assertSame('ditolak', $row->status);
        $this->assertSame('Tidak ada permintaan kerja', $row->decision_note);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRecord', 'entity_id' => $id, 'action' => 'tolak']);

        $this->store(['starts_at' => '2030-05-01T18:30', 'ends_at' => '2030-05-01T19:30'])->assertSessionHasNoErrors(); // waktu yang sama boleh diajukan ulang
    }

    public function test_approval_is_refused_when_the_employee_became_inactive_but_rejection_is_allowed(): void
    {
        $id = $this->insertOvertime($this->employee, '2030-05-01T18:00', '2030-05-01T20:00');
        DB::table('employees')->where('id', $this->employee)->update(['status' => 'nonaktif']);

        $this->actingAs($this->owner)->post(route('overtime.approve', $id))->assertSessionHasErrors('overtime');
        $this->assertSame('menunggu', $this->row($id)->status);

        $this->actingAs($this->owner)->post(route('overtime.reject', $id), ['decision_note' => 'Karyawan berhenti'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak', $this->row($id)->status);
    }

    public function test_only_pending_requests_can_be_deleted_and_the_attachment_goes_with_them(): void
    {
        $this->store(['attachment' => $this->pdf()])->assertSessionHasNoErrors();
        $pending = $this->row();
        $key = DB::table('files')->where('id', $pending->attachment_file_id)->value('storage_key');

        $this->actingAs($this->owner)->delete(route('overtime.destroy', $pending->id))->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengajuan lembur dihapus.');

        $this->assertDatabaseMissing('overtime_records', ['id' => $pending->id]);
        $this->assertDatabaseMissing('files', ['id' => $pending->attachment_file_id]);
        Storage::disk('local')->assertMissing($key);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRecord', 'entity_id' => $pending->id, 'action' => 'hapus']);

        $approved = $this->insertOvertime($this->employee, '2030-05-02T18:00', '2030-05-02T20:00', 'disetujui');
        $rejected = $this->insertOvertime($this->employee, '2030-05-03T18:00', '2030-05-03T20:00', 'ditolak');

        foreach ([$approved, $rejected] as $id) {
            $this->actingAs($this->owner)->delete(route('overtime.destroy', $id))->assertSessionHasErrors('overtime');
            $this->assertDatabaseHas('overtime_records', ['id' => $id]);
        }
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $id = $this->insertOvertime($this->employee, '2030-05-01T18:00', '2030-05-01T20:00');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('overtime.index'))->assertForbidden();
        $this->actingAs($user)->post(route('overtime.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->get(route('overtime.attachment', $id))->assertForbidden();
        $this->actingAs($user)->post(route('overtime.approve', $id))->assertForbidden();
        $this->actingAs($user)->post(route('overtime.reject', $id), ['decision_note' => 'x'])->assertForbidden();
        $this->actingAs($user)->delete(route('overtime.destroy', $id))->assertForbidden();
        $this->assertSame('menunggu', $this->row($id)->status);
        $this->assertDatabaseCount('overtime_records', 1);

        auth()->logout();
        $this->get(route('overtime.index'))->assertRedirect();
        $this->post(route('overtime.store'), $this->payload())->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_data(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $id = $this->insertOvertime($foreignEmployee, '2030-05-01T18:00', '2030-05-01T20:00', 'menunggu', 'Milik B', $other, $otherOwner->id);

        $this->actingAs($this->owner)->post(route('overtime.approve', $id))->assertNotFound();
        $this->actingAs($this->owner)->post(route('overtime.reject', $id), ['decision_note' => 'x'])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('overtime.destroy', $id))->assertNotFound();
        $this->actingAs($this->owner)->get(route('overtime.attachment', $id))->assertNotFound();
        $this->store(['employee_id' => $foreignEmployee])->assertSessionHasErrors('employee_id');

        $this->assertSame('menunggu', $this->row($id)->status);
        $this->assertDatabaseCount('overtime_records', 1);
    }

    public function test_attachment_is_served_only_to_the_owner_of_the_same_company(): void
    {
        $this->store(['attachment' => $this->pdf()])->assertSessionHasNoErrors();
        $withPdf = (int) $this->row()->id;
        $this->store(['starts_at' => '2030-05-02T18:00', 'ends_at' => '2030-05-02T20:00', 'attachment' => UploadedFile::fake()->image('foto.png', 600, 600)])->assertSessionHasNoErrors();
        $withImage = (int) $this->row()->id;
        $none = $this->insertOvertime($this->employee, '2030-05-03T18:00', '2030-05-03T20:00');

        $pdf = $this->actingAs($this->owner)->get(route('overtime.attachment', $withPdf))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $pdf->headers->get('Content-Disposition')); // PDF selalu diunduh
        $this->assertStringContainsString('no-store', (string) $pdf->headers->get('Cache-Control'));

        $image = $this->actingAs($this->owner)->get(route('overtime.attachment', $withImage))->assertOk();
        $this->assertSame('image/jpeg', $image->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $image->headers->get('Content-Disposition'));

        $this->actingAs($this->owner)->get(route('overtime.attachment', $none))->assertNotFound();

        $other = $this->createCompany('PT B');
        $this->actingAs($this->createOwner($other, 'owner@b.test'))->get(route('overtime.attachment', $withPdf))->assertNotFound();
    }

    public function test_index_filters_tabs_counts_and_local_day_boundaries(): void
    {
        $second = $this->insertEmployee($this->company, $this->owner, 'K002', true);
        $division = $this->insertDivision($this->company, 'Operasional');
        $this->setEmployeeReference($second, 'division_id', $division);
        $location = $this->insertLocation($this->company, 'Kantor Pusat');
        $this->placeEmployee($this->company, $location, $this->employee, $this->owner->id);

        $r1 = $this->insertOvertime($this->employee, '2030-05-02T18:00', '2030-05-02T20:00', 'menunggu', 'Lembur gudang');
        $r2 = $this->insertOvertime($this->employee, '2030-05-10T08:00', '2030-05-10T12:00', 'disetujui');
        $r3 = $this->insertOvertime($second, '2030-05-15T18:00', '2030-05-15T19:00', 'ditolak');
        $r4 = $this->insertOvertime($second, '2030-06-02T18:00', '2030-06-02T19:00');
        $r5 = $this->insertOvertime($this->employee, '2030-05-31T23:30', '2030-06-01T01:00');   // mulai 31 Mei waktu lokal, melewati tengah malam
        $r6 = $this->insertOvertime($second, '2030-06-01T00:30', '2030-06-01T02:00');            // 1 Juni lokal, tetapi masih 31 Mei di UTC

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertOvertime($this->insertEmployee($other, $otherOwner, 'K001', true), '2030-05-05T18:00', '2030-05-05T19:00', 'menunggu', 'Milik B', $other, $otherOwner->id);

        $may = ['from' => '2030-05-01', 'to' => '2030-05-31'];

        $this->actingAs($this->owner)->get(route('overtime.index', $may))->assertInertia(fn (Assert $page) => $page
            ->component('overtime/index', false)
            ->where('filters.tab', 'menunggu')
            ->where('filters.from', '2030-05-01')
            ->where('filters.to', '2030-05-31')
            ->has('records.data', 2)
            ->where('records.data.0.id', $r5)
            ->where('records.data.0.date', '2030-05-31')
            ->where('records.data.0.start_time', '23:30')
            ->where('records.data.0.end_time', '01:00')
            ->where('records.data.0.end_date', '2030-06-01')
            ->where('records.data.0.duration_minutes', 90)
            ->where('records.data.0.duration_label', '1 Jam 30 Menit')
            ->where('records.data.1.id', $r1)
            ->where('records.data.1.end_date', null)
            ->where('records.data.1.employee.full_name', 'Karyawan K001')
            ->where('records.data.1.reason', 'Lembur gudang')
            ->where('records.data.1.status_label', 'Menunggu')
            ->where('records.data.1.can_delete', true)
            ->where('records.data.1.attachment_url', null)
            ->where('counts', ['menunggu' => 2, 'disetujui' => 1, 'ditolak' => 1, 'semua' => 4])
            ->where('approvedMinutes', 240)
            ->has('options.divisions', 1)
            ->has('options.locations', 1)
            ->has('options.employees', 2)
            ->where('defaults.max_minutes', 1440)
            ->missing('records.data.0.company_id'));

        $number = $this->actingAs($this->owner)->get(route('overtime.index', $may))->viewData('page')['props']['records']['data'][0]['number'];
        $this->assertMatchesRegularExpression('/^LMB-\d{8}-\d{5}$/', $number);

        $ids = fn (array $query) => collect($this->actingAs($this->owner)->get(route('overtime.index', $query))->viewData('page')['props']['records']['data'])->pluck('id')->all();

        $this->assertSame([$r5, $r3, $r2, $r1], $ids($may + ['tab' => 'semua']));      // terbaru lebih dulu
        $this->assertSame([$r2], $ids($may + ['tab' => 'disetujui']));
        $this->assertSame([$r3], $ids($may + ['tab' => 'ditolak']));
        $this->assertSame([$r5, $r1], $ids($may + ['tab' => 'tidak-dikenal']));         // tab asing kembali ke menunggu
        $this->assertSame([$r3], $ids($may + ['tab' => 'semua', 'division_id' => $division]));
        $this->assertSame([$r5, $r2, $r1], $ids($may + ['tab' => 'semua', 'location_id' => $location]));
        $this->assertSame([$r3], $ids($may + ['tab' => 'semua', 'search' => 'k002']));
        $this->assertSame([$r1], $ids($may + ['tab' => 'semua', 'search' => 'gudang']));
        $this->assertSame([], $ids($may + ['tab' => 'semua', 'search' => 'tidak ada']));
        $this->assertSame([$r4, $r6], $ids(['from' => '2030-06-01', 'to' => '2030-06-30', 'tab' => 'semua'])); // batas hari mengikuti WIB
    }

    public function test_invalid_period_falls_back_to_the_current_month(): void
    {
        $start = now(self::TZ)->startOfMonth()->toDateString();
        $end = now(self::TZ)->endOfMonth()->toDateString();

        foreach ([[], ['from' => 'abc', 'to' => 'xyz'], ['from' => '2030-05-31', 'to' => '2030-05-01'], ['from' => '2020-01-01', 'to' => '2030-01-01'], ['from' => '1999-01-01', 'to' => '1999-01-31']] as $query) {
            $props = $this->actingAs($this->owner)->get(route('overtime.index', $query))->viewData('page')['props'];

            $this->assertSame($start, $props['filters']['from']);
            $this->assertSame($end, $props['filters']['to']);
        }
    }

    public function test_database_enforces_the_overtime_rules(): void
    {
        $id = $this->insertOvertime($this->employee, '2030-05-01T18:00', '2030-05-01T20:00');

        $this->assertRejected(fn () => $this->insertOvertime($this->employee, '2030-05-01T19:00', '2030-05-01T21:00'));            // bertumpuk dengan lembur aktif
        $this->insertOvertime($this->employee, '2030-05-01T20:00', '2030-05-01T21:00');                                              // menempel: boleh
        $this->insertOvertime($this->employee, '2030-05-01T19:00', '2030-05-01T19:30', 'ditolak');                                   // yang ditolak tidak menghalangi

        $update = fn (array $values) => fn () => DB::table('overtime_records')->where('id', $id)->update($values);

        $this->assertRejected($update(['status' => 'disetujui']));                                                                   // keputusan tanpa pemutus
        $this->assertRejected($update(['status' => 'aneh']));
        $this->assertRejected($update(['duration_minutes' => 61]));                                                                  // durasi tidak sama dengan selisih waktu
        $this->assertRejected($update(['ends_at' => '2030-05-01 10:00:00+00']));                                                     // selesai sebelum mulai
        $this->assertRejected(fn () => $this->insertOvertime($this->employee, '2030-05-10T00:00', '2030-05-11T00:01'));             // lebih dari 24 jam
        $this->assertRejected($update(['payroll_item_id' => 999999]));                                                               // rujukan gaji tidak ada

        $this->assertSame('menunggu', $this->row($id)->status);
        $this->assertSame(3, DB::table('overtime_records')->count());
    }
}
