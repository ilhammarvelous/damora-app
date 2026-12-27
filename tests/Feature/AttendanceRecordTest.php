<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAttendance;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\TestCase;

class AttendanceRecordTest extends TestCase
{
    use CreatesAttendance;
    use CreatesLeaves;
    use CreatesLocations;
    use CreatesTenants;
    use CreatesWorkSchedules;
    use RefreshDatabase;

    private const DATE = '2026-01-05'; // Senin

    private Company $company;
    private User $owner;
    private int $office;
    private int $employee;
    private WorkSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->company = $this->createCompany('PT A');
        DB::table('companies')->where('id', $this->company->id)->update(['timezone' => 'Asia/Jakarta']);
        $this->company->refresh();
        $this->owner = $this->createOwner($this->company);
        $this->office = $this->insertLocation($this->company, 'Kantor Pusat');
        $this->schedule = $this->makeOffice($this->company, 'Office Hour', [1, 2, 3, 4, 5, 6], '08:00', '17:00');
        $this->employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->placeEmployee($this->company, $this->office, $this->employee, $this->owner->id);
        $this->assignSchedule($this->employee, $this->schedule);
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'employee_id' => $this->employee,
            'location_id' => $this->office,
            'clock_in_at' => self::DATE.'T08:10',
            'clock_out_at' => self::DATE.'T16:30',
        ], $override);
    }

    private function store(array $override = [])
    {
        return $this->actingAs($this->owner)->withHeader('User-Agent', self::CHROME_UA)->post(route('attendance.store'), $this->payload($override));
    }

    private function change(int $id, array $override = [])
    {
        $base = ['clock_in_at' => self::DATE.'T08:10', 'clock_out_at' => self::DATE.'T16:30'];

        return $this->actingAs($this->owner)->put(route('attendance.update', $id), array_merge($base, $override));
    }

    private function day(?string $date = null): ?object
    {
        return DB::table('attendance_days')->where('work_date', $date ?? self::DATE)->first();
    }

    public function test_owner_records_attendance_with_computed_summary_schedule_snapshot_and_device(): void
    {
        $this->store()->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Kehadiran berhasil ditambahkan.');

        $day = $this->day();
        $this->assertSame($this->company->id, $day->company_id);
        $this->assertSame($this->employee, $day->employee_id);
        $this->assertSame('terlambat', $day->status);
        $this->assertSame(10, (int) $day->late_minutes);
        $this->assertSame(30, (int) $day->early_leave_minutes);
        $this->assertSame(500, (int) $day->work_minutes);
        $this->assertSame('normal', $day->adjustment);
        $this->assertSame($this->schedule->id, $day->schedule_id);
        $this->assertSame('08:00', substr((string) $day->scheduled_clock_in, 0, 5));
        $this->assertSame('17:00', substr((string) $day->scheduled_clock_out, 0, 5));
        $this->assertSame(5, (int) $day->scheduled_tolerance_minutes);
        $this->assertSame('2026-01-05 01:10', $this->stored($day, 'clock_in_at')); // 08:10 WIB
        $this->assertSame('2026-01-05 09:30', $this->stored($day, 'clock_out_at'));

        $logs = DB::table('attendance_logs')->orderBy('id')->get();
        $this->assertSame(['masuk', 'pulang'], $logs->pluck('log_type')->all());

        foreach ($logs as $log) {
            $this->assertSame($this->office, $log->location_id);
            $this->assertSame($this->owner->id, $log->recorded_by);
            $this->assertSame(self::CHROME_UA, $log->device_info);
            $this->assertSame('127.0.0.1', $log->ip_address);
            $this->assertNull($log->latitude);
        }

        $this->assertSame('2026-01-05 01:10', $this->stored($logs[0], 'occurred_at'));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'AttendanceDay', 'entity_id' => $day->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_status_rules_for_tolerance_dispensation_missing_checkout_and_days_off(): void
    {
        foreach ([
            // tanggal, masuk, pulang, penyesuaian, status, terlambat, pulang cepat
            ['2026-01-05', '08:05', '17:00', null, 'tepat_waktu', 0, 0],          // tepat pada batas toleransi
            ['2026-01-06', '08:06', '17:00', null, 'terlambat', 6, 0],
            ['2026-01-07', '09:00', '15:00', 'dispensasi', 'tepat_waktu', 0, 0],  // terlambat dan pulang cepat dimaafkan
            ['2026-01-08', '07:50', null, null, 'tepat_waktu', 0, 0],             // belum pulang
            ['2026-01-11', '10:00', '12:00', null, 'tepat_waktu', 0, 0],          // hari Minggu tanpa jam kerja
        ] as [$date, $in, $out, $adjustment, $status, $late, $early]) {
            $this->store(['clock_in_at' => $date.'T'.$in, 'clock_out_at' => $out === null ? null : $date.'T'.$out] + ($adjustment ? ['adjustment' => $adjustment] : []))
                ->assertSessionHasNoErrors();

            $row = $this->day($date);
            $this->assertSame($status, $row->status, $date);
            $this->assertSame($late, (int) $row->late_minutes, $date);
            $this->assertSame($early, (int) $row->early_leave_minutes, $date);
        }

        $this->assertNull($this->day('2026-01-08')->work_minutes);
        $this->assertSame('dispensasi', $this->day('2026-01-07')->adjustment);

        $sunday = $this->day('2026-01-11');
        $this->assertNull($sunday->scheduled_start_at);
        $this->assertSame($this->schedule->id, $sunday->schedule_id);
    }

    public function test_photos_are_reprocessed_stored_with_retention_and_linked_to_each_side(): void
    {
        $this->store(['photo_in' => UploadedFile::fake()->image('masuk.png', 600, 600), 'photo_out' => UploadedFile::fake()->image('pulang.jpg', 600, 800)])
            ->assertSessionHasNoErrors();

        $logs = DB::table('attendance_logs')->orderBy('id')->get();
        $this->assertCount(2, $logs);

        foreach ($logs as $log) {
            $file = DB::table('files')->where('id', $log->photo_file_id)->first();

            $this->assertSame('attendance_photo', $file->purpose);
            $this->assertSame('image/jpeg', $file->mime_type);
            $this->assertSame('2027-01-05', substr((string) $file->retain_until, 0, 10)); // 12 bulan setelah hari kehadiran
            Storage::disk('local')->assertExists($file->storage_key);
        }

        $this->assertSame(2, DB::table('files')->count());
    }

    public function test_invalid_input_is_rejected_without_leaving_anything(): void
    {
        $this->store(['employee_id' => null])->assertSessionHasErrors('employee_id');
        $this->store(['location_id' => null])->assertSessionHasErrors('location_id');
        $this->store(['clock_in_at' => ''])->assertSessionHasErrors('clock_in_at');
        $this->store(['clock_in_at' => '05/01/2026 08:10'])->assertSessionHasErrors('clock_in_at');
        $this->store(['clock_out_at' => self::DATE.'T08:00'])->assertSessionHasErrors('clock_out_at');                          // sebelum waktu hadir
        $this->store(['clock_out_at' => '2026-01-06T08:11'])->assertSessionHasErrors('clock_out_at');                           // lebih dari 24 jam
        $this->store(['adjustment' => 'aneh'])->assertSessionHasErrors('adjustment');
        $this->store(['overtime_starts_at' => self::DATE.'T18:00'])->assertSessionHasErrors('overtime_ends_at');                // lembur setengah terisi
        $this->store(['photo_in' => UploadedFile::fake()->image('kecil.jpg', 100, 100)])->assertSessionHasErrors('photo_in');
        $this->store(['photo_in' => UploadedFile::fake()->createWithContent('palsu.jpg', 'bukan gambar')])->assertSessionHasErrors('photo_in');
        $this->store(['photo_out' => UploadedFile::fake()->image('lebar.jpg', 5000, 300)])->assertSessionHasErrors('photo_out');

        $this->assertDatabaseCount('attendance_days', 0);
        $this->assertDatabaseCount('attendance_logs', 0);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_employee_and_office_must_be_valid_for_this_company_and_date(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', true);
        $foreignOffice = $this->insertLocation($other, 'Milik B');
        $inactiveOffice = $this->insertLocation($this->company, 'Tutup', 'atur_lokasi', false);
        $unplacedOffice = $this->insertLocation($this->company, 'Cabang');

        $this->store(['employee_id' => $foreignEmployee])->assertSessionHasErrors('employee_id');
        $this->store(['employee_id' => 999999])->assertSessionHasErrors('employee_id');
        $this->store(['location_id' => $foreignOffice])->assertSessionHasErrors('location_id');
        $this->store(['location_id' => $inactiveOffice])->assertSessionHasErrors('location_id');
        $this->store(['location_id' => $unplacedOffice])->assertSessionHasErrors('location_id');                                   // belum ditempatkan di kantor itu
        $this->store(['location_id' => 999999])->assertSessionHasErrors('location_id');
        $this->store(['clock_in_at' => '2019-12-31T08:00', 'clock_out_at' => null])->assertSessionHasErrors('clock_in_at');         // sebelum bergabung
        $this->assertDatabaseCount('attendance_days', 0);

        // Karyawan yang sudah berhenti tetap bisa dicatat selama tanggalnya masih masa kerjanya
        DB::table('employees')->where('id', $this->employee)->update(['status' => 'nonaktif', 'end_date' => '2026-01-10']);
        $this->store()->assertSessionHasNoErrors();
        $this->store(['clock_in_at' => '2026-01-12T08:00', 'clock_out_at' => null])->assertSessionHasErrors('clock_in_at');        // setelah berhenti
        $this->assertDatabaseCount('attendance_days', 1);
    }

    public function test_one_attendance_per_day_leave_days_are_protected_and_absent_rows_are_reused(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $this->store()->assertSessionHasErrors('clock_in_at');
        $this->assertDatabaseCount('attendance_logs', 2);

        $this->seedLeaveDay($this->company, $this->employee, $this->owner->id, '2026-01-06');
        $this->store(['clock_in_at' => '2026-01-06T08:00', 'clock_out_at' => null])->assertSessionHasErrors('clock_in_at');
        $this->assertSame('izin', $this->day('2026-01-06')->status);

        // Baris alpa tanpa catatan dipakai ulang, bukan digandakan
        $absentId = DB::table('attendance_days')->insertGetId(['company_id' => $this->company->id, 'employee_id' => $this->employee, 'work_date' => '2026-01-07', 'status' => 'alpa', 'late_minutes' => 0]);
        $this->store(['clock_in_at' => '2026-01-07T08:00', 'clock_out_at' => null])->assertSessionHasNoErrors();
        $this->assertSame($absentId, $this->day('2026-01-07')->id);
        $this->assertSame('tepat_waktu', $this->day('2026-01-07')->status);
        $this->assertSame(1, DB::table('attendance_days')->where('work_date', '2026-01-07')->count());
    }

    public function test_overtime_in_the_form_is_approved_linked_and_rolled_back_on_failure(): void
    {
        $this->store(['overtime_starts_at' => self::DATE.'T18:30', 'overtime_ends_at' => self::DATE.'T20:20'])->assertSessionHasNoErrors();

        $day = $this->day();
        $overtime = DB::table('overtime_records')->first();
        $this->assertSame('disetujui', $overtime->status);
        $this->assertSame(110, (int) $overtime->duration_minutes);
        $this->assertSame($day->id, $overtime->attendance_day_id);
        $this->assertSame($this->owner->id, $overtime->decided_by);
        $this->assertSame($this->owner->id, $overtime->requested_by);
        $this->assertSame('Lembur dicatat bersama kehadiran.', $overtime->reason);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRecord', 'entity_id' => $overtime->id, 'action' => 'setujui']);

        $this->store([
            'clock_in_at' => '2026-01-06T08:00',
            'clock_out_at' => '2026-01-06T17:00',
            'overtime_starts_at' => '2026-01-06T18:00',
            'overtime_ends_at' => '2026-01-06T19:00',
            'overtime_reason' => 'Stok opname',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Stok opname', DB::table('overtime_records')->orderByDesc('id')->value('reason'));

        // Lembur tidak valid atau bertumpuk: kehadirannya pun tidak tersimpan
        $this->store([
            'clock_in_at' => '2026-01-07T08:00',
            'clock_out_at' => '2026-01-07T17:00',
            'overtime_starts_at' => '2026-01-07T19:00',
            'overtime_ends_at' => '2026-01-07T18:00',
        ])->assertSessionHasErrors('overtime_ends_at');
        $this->seedOvertime($this->company, $this->employee, $this->owner->id, '2026-01-08T18:00', '2026-01-08T19:00');
        $this->store([
            'clock_in_at' => '2026-01-08T08:00',
            'clock_out_at' => '2026-01-08T17:00',
            'overtime_starts_at' => '2026-01-08T18:30',
            'overtime_ends_at' => '2026-01-08T20:00',
        ])->assertSessionHasErrors('overtime_starts_at');

        $this->assertNull($this->day('2026-01-07'));
        $this->assertNull($this->day('2026-01-08'));
        $this->assertSame(2, DB::table('attendance_days')->count());
        $this->assertSame(3, DB::table('overtime_records')->count());
    }

    public function test_owner_updates_times_and_status_with_audit_and_unchanged_update_is_not_audited(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $id = $this->day()->id;

        $this->change($id)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'AttendanceDay', 'entity_id' => $id, 'action' => 'ubah']);

        $this->change($id, ['clock_in_at' => self::DATE.'T08:00', 'clock_out_at' => self::DATE.'T17:00'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Kehadiran berhasil diperbarui.');

        $day = $this->day();
        $this->assertSame('tepat_waktu', $day->status);
        $this->assertSame(0, (int) $day->late_minutes);
        $this->assertSame(0, (int) $day->early_leave_minutes);
        $this->assertSame(540, (int) $day->work_minutes);
        $this->assertSame('2026-01-05 01:00', $this->stored($day, 'clock_in_at'));
        $this->assertSame('2026-01-05 01:00', $this->stored(DB::table('attendance_logs')->where('log_type', 'masuk')->first(), 'occurred_at'));
        $this->assertSame('2026-01-05 10:00', $this->stored(DB::table('attendance_logs')->where('log_type', 'pulang')->first(), 'occurred_at'));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'AttendanceDay', 'entity_id' => $id, 'action' => 'ubah']);

        // Dispensasi menghapus terlambat; tidak mengirim isian status presensi tidak mengubahnya
        $this->change($id, ['clock_in_at' => self::DATE.'T09:00', 'adjustment' => 'dispensasi'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $this->day()->late_minutes);
        $this->change($id, ['clock_in_at' => self::DATE.'T09:05'])->assertSessionHasNoErrors();
        $this->assertSame('dispensasi', $this->day()->adjustment);
        $this->assertSame(0, (int) $this->day()->late_minutes);
    }

    public function test_checkout_can_be_added_and_removed_and_the_date_cannot_change(): void
    {
        $this->store(['clock_out_at' => null])->assertSessionHasNoErrors();
        $id = $this->day()->id;
        $this->assertSame(1, DB::table('attendance_logs')->count());

        $this->change($id, ['clock_out_at' => self::DATE.'T17:00'])->assertSessionHasNoErrors();
        $out = DB::table('attendance_logs')->where('log_type', 'pulang')->first();
        $this->assertSame($this->office, $out->location_id);
        $this->assertSame($this->owner->id, $out->recorded_by);
        $this->assertSame(0, (int) $this->day()->early_leave_minutes);

        $this->change($id, ['clock_out_at' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('attendance_logs')->where('log_type', 'pulang')->count());
        $this->assertNull($this->day()->clock_out_at);
        $this->assertNull($this->day()->work_minutes);

        $this->change($id, ['clock_in_at' => '2026-01-06T08:00', 'clock_out_at' => null])->assertSessionHasErrors('clock_in_at'); // tanggal tidak boleh berubah
        $this->change($id, ['clock_out_at' => self::DATE.'T08:00'])->assertSessionHasErrors('clock_out_at');                       // sebelum waktu hadir
        $this->assertSame(self::DATE, substr((string) $this->day()->work_date, 0, 10));
    }

    public function test_leave_days_and_rows_without_logs_cannot_be_updated_or_deleted(): void
    {
        $leave = $this->seedLeaveDay($this->company, $this->employee, $this->owner->id, '2026-01-06');
        $absent = DB::table('attendance_days')->insertGetId(['company_id' => $this->company->id, 'employee_id' => $this->employee, 'work_date' => '2026-01-07', 'status' => 'alpa', 'late_minutes' => 0]);

        foreach ([$leave, $absent] as $id) {
            $this->change($id)->assertSessionHasErrors('attendance');
            $this->actingAs($this->owner)->delete(route('attendance.destroy', $id))->assertSessionHasErrors('attendance');
            $this->assertDatabaseHas('attendance_days', ['id' => $id]);
        }

        $this->actingAs($this->owner)->getJson(route('attendance.show', $leave))->assertNotFound();
    }

    public function test_photos_can_be_replaced_and_removed_and_old_files_are_deleted(): void
    {
        $this->store(['photo_in' => UploadedFile::fake()->image('lama.jpg', 600, 600)])->assertSessionHasNoErrors();
        $id = $this->day()->id;
        $oldFile = DB::table('files')->first();

        $this->change($id, ['photo_in' => UploadedFile::fake()->image('baru.jpg', 600, 600)])->assertSessionHasNoErrors();

        $newId = (int) DB::table('attendance_logs')->where('log_type', 'masuk')->value('photo_file_id');
        $this->assertNotSame((int) $oldFile->id, $newId);
        $this->assertDatabaseMissing('files', ['id' => $oldFile->id]);
        Storage::disk('local')->assertMissing($oldFile->storage_key);
        Storage::disk('local')->assertExists(DB::table('files')->where('id', $newId)->value('storage_key'));

        $this->change($id, ['remove_photo_in' => 1])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('attendance_logs')->where('log_type', 'masuk')->value('photo_file_id'));
        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Foto pulang butuh waktu pulang
        $this->change($id, ['clock_out_at' => '', 'photo_out' => UploadedFile::fake()->image('pulang.jpg', 600, 600)])->assertSessionHasErrors('photo_out');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_linked_overtime_can_be_changed_cleared_and_added_from_the_attendance_form(): void
    {
        $this->store(['overtime_starts_at' => self::DATE.'T18:30', 'overtime_ends_at' => self::DATE.'T20:20'])->assertSessionHasNoErrors();
        $id = $this->day()->id;
        $overtimeId = (int) DB::table('overtime_records')->value('id');

        // Tanpa isian lembur: tidak disentuh
        $this->change($id)->assertSessionHasNoErrors();
        $this->assertSame(110, (int) DB::table('overtime_records')->where('id', $overtimeId)->value('duration_minutes'));

        // Diubah: catatan yang sama, tetap disetujui
        $this->change($id, ['overtime_starts_at' => self::DATE.'T18:00', 'overtime_ends_at' => self::DATE.'T20:00', 'overtime_reason' => 'Rapat'])->assertSessionHasNoErrors();
        $row = DB::table('overtime_records')->where('id', $overtimeId)->first();
        $this->assertSame(120, (int) $row->duration_minutes);
        $this->assertSame('disetujui', $row->status);
        $this->assertSame('Rapat', $row->reason);
        $this->assertSame(1, DB::table('overtime_records')->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRecord', 'entity_id' => $overtimeId, 'action' => 'ubah']);

        // Dikosongkan: lembur terhubung dihapus
        $this->change($id, ['overtime_starts_at' => '', 'overtime_ends_at' => '', 'overtime_reason' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('overtime_records')->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'OvertimeRecord', 'entity_id' => $overtimeId, 'action' => 'hapus']);

        // Ditambahkan kemudian
        $this->change($id, ['overtime_starts_at' => self::DATE.'T19:00', 'overtime_ends_at' => self::DATE.'T20:00'])->assertSessionHasNoErrors();
        $this->assertSame($id, (int) DB::table('overtime_records')->value('attendance_day_id'));

        // Setengah terisi ditolak
        $this->change($id, ['overtime_starts_at' => self::DATE.'T19:00', 'overtime_ends_at' => ''])->assertSessionHasErrors('overtime_ends_at');
    }

    public function test_deleting_removes_the_record_photos_and_linked_overtime_only(): void
    {
        $this->store([
            'photo_in' => UploadedFile::fake()->image('masuk.jpg', 600, 600),
            'overtime_starts_at' => self::DATE.'T18:30', 'overtime_ends_at' => self::DATE.'T20:20',
        ])->assertSessionHasNoErrors();
        $id = $this->day()->id;
        $unlinked = $this->seedOvertime($this->company, $this->employee, $this->owner->id, self::DATE.'T21:00', self::DATE.'T22:00'); // dari menu Lembur

        $this->actingAs($this->owner)->delete(route('attendance.destroy', $id))->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Kehadiran berhasil dihapus.');

        $this->assertDatabaseMissing('attendance_days', ['id' => $id]);
        $this->assertSame(0, DB::table('attendance_logs')->count());
        $this->assertSame(0, DB::table('files')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([$unlinked], DB::table('overtime_records')->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'AttendanceDay', 'entity_id' => $id, 'action' => 'hapus']);

        // Setelah dihapus, kehadiran bisa ditambahkan lagi
        $this->store()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('attendance_days', 1);
    }

    public function test_show_returns_times_positions_devices_and_overtime(): void
    {
        $mobile = $this->seedAttendance($this->company, $this->employee, $this->office, $this->owner->id, self::DATE, '08:02', '17:05', true, 0, 0, $this->schedule->id);
        $overtime = $this->seedOvertime($this->company, $this->employee, $this->owner->id, self::DATE.'T18:30', self::DATE.'T20:20');

        $this->actingAs($this->owner)->getJson(route('attendance.show', $mobile))->assertOk()
            ->assertJsonPath('employee.employee_code', 'K001')
            ->assertJsonPath('date', self::DATE)
            ->assertJsonPath('location.name', 'Kantor Pusat')
            ->assertJsonPath('location.gps_mode', 'atur_lokasi')
            ->assertJsonPath('location.radius_m', 50)
            ->assertJsonPath('clock_in_at', self::DATE.'T08:02')
            ->assertJsonPath('clock_out_at', self::DATE.'T17:05')
            ->assertJsonPath('adjustment', 'normal')
            ->assertJsonPath('schedule.type', 'office')
            ->assertJsonPath('check_in.platform', 'mobile')
            ->assertJsonPath('check_in.platform_label', 'Mobile')
            ->assertJsonPath('check_in.device', 'Android 14; Pixel 7')
            ->assertJsonPath('check_in.point.latitude', -7.257472)
            ->assertJsonPath('check_in.point.distance_m', 12.5)
            ->assertJsonPath('check_in.point.within_geofence', true)
            ->assertJsonPath('check_in.photo_url', null)
            ->assertJsonPath('overtime', null)
            ->assertJsonCount(1, 'other_overtime')
            ->assertJsonPath('other_overtime.0.id', $overtime)
            ->assertJsonPath('other_overtime.0.start_time', '18:30');

        $this->store(['clock_in_at' => '2026-01-06T08:00', 'clock_out_at' => null, 'overtime_starts_at' => '2026-01-06T18:00', 'overtime_ends_at' => '2026-01-06T19:00', 'overtime_reason' => 'Stok'])
            ->assertSessionHasNoErrors();
        $web = $this->day('2026-01-06')->id;

        $this->actingAs($this->owner)->getJson(route('attendance.show', $web))->assertOk()
            ->assertJsonPath('check_in.platform', 'website')
            ->assertJsonPath('check_in.device', 'Chrome • Windows')
            ->assertJsonPath('check_in.point', null)
            ->assertJsonPath('check_out', null)
            ->assertJsonPath('overtime.starts_at', '2026-01-06T18:00')
            ->assertJsonPath('overtime.reason', 'Stok');
    }

    public function test_photo_endpoint_serves_inline_or_download_only_to_the_owner(): void
    {
        $this->store(['photo_in' => UploadedFile::fake()->image('masuk.jpg', 600, 600)])->assertSessionHasNoErrors();
        $id = $this->day()->id;

        $inline = $this->actingAs($this->owner)->get(route('attendance.photo', [$id, 'masuk']))->assertOk();
        $this->assertSame('image/jpeg', $inline->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $inline->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $inline->headers->get('Cache-Control'));

        $download = $this->actingAs($this->owner)->get(route('attendance.photo', [$id, 'masuk']).'?unduh=1')->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));

        $this->actingAs($this->owner)->get(route('attendance.photo', [$id, 'pulang']))->assertNotFound(); // tidak punya foto pulang
        $this->actingAs($this->owner)->get('/kehadiran/'.$id.'/foto/lain')->assertNotFound();
        $this->actingAs($this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test'))->get(route('attendance.photo', [$id, 'masuk']))->assertForbidden();

        $other = $this->createCompany('PT B');
        $this->actingAs($this->createOwner($other, 'owner@b.test'))->get(route('attendance.photo', [$id, 'masuk']))->assertNotFound();
    }

    public function test_employee_role_guest_and_other_company_cannot_use_the_endpoints(): void
    {
        $id = $this->seedAttendance($this->company, $this->employee, $this->office, $this->owner->id, self::DATE, '08:00', '17:00');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('attendance.index'))->assertForbidden();
        $this->actingAs($user)->get(route('attendance.history'))->assertForbidden();
        $this->actingAs($user)->get(route('attendance.recap'))->assertForbidden();
        $this->actingAs($user)->getJson(route('attendance.card', $this->employee))->assertForbidden();
        $this->actingAs($user)->getJson(route('attendance.show', $id))->assertForbidden();
        $this->actingAs($user)->post(route('attendance.store'), $this->payload(['clock_in_at' => '2026-01-06T08:00']))->assertForbidden();
        $this->actingAs($user)->put(route('attendance.update', $id), $this->payload())->assertForbidden();
        $this->actingAs($user)->delete(route('attendance.destroy', $id))->assertForbidden();
        $this->assertDatabaseCount('attendance_days', 1);

        auth()->logout();
        $this->get(route('attendance.index'))->assertRedirect();

        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $foreignEmployee = $this->insertEmployee($other, $otherOwner, 'K001', true);

        $this->actingAs($otherOwner)->getJson(route('attendance.show', $id))->assertNotFound();
        $this->actingAs($otherOwner)->put(route('attendance.update', $id), $this->payload())->assertNotFound();
        $this->actingAs($otherOwner)->delete(route('attendance.destroy', $id))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('attendance.card', $foreignEmployee))->assertNotFound();
        $this->assertDatabaseHas('attendance_days', ['id' => $id]);
    }
}
