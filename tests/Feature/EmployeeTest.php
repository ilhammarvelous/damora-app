<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Services\Employees\EmployeeRelationSync;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Concerns\CreatesEmployeeReferences;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesLocations;
use Tests\Concerns\CreatesPayroll;
use Tests\Concerns\CreatesWorkSchedules;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use CreatesEmployeeReferences;
    use CreatesLeaves;
    use CreatesLocations;
    use CreatesPayroll;
    use CreatesWorkSchedules;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;
    private int $office;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
        $this->office = $this->insertLocation($this->company, 'Kantor Pusat');
    }

    /** @return array<string, mixed> mode Simpel: enam isian */
    private function payload(array $override = []): array
    {
        return array_merge([
            'full_name' => 'Budi Santoso',
            'email' => 'budi@damora.test',
            'phone' => '0812-0000-0001',
            'employee_code' => 'K001',
            'location_ids' => [$this->office],
        ], $override);
    }

    private function create(array $override = [])
    {
        return $this->actingAs($this->owner)->post(route('employees.store'), $this->payload($override));
    }

    private function change(int $id, array $override = [])
    {
        return $this->actingAs($this->owner)->put(route('employees.update', $id), $this->payload($override));
    }

    private function row(string $code = 'K001'): object
    {
        return DB::table('employees')->where('employee_code', $code)->first();
    }

    private function model(string $code = 'K001'): Employee
    {
        return Employee::withoutGlobalScopes()->where('employee_code', $code)->firstOrFail();
    }

    /** @return array<string, mixed> mode Detail: semua isian */
    private function fullPayload(array $override = []): array
    {
        return $this->payload(array_merge([
            'birth_place' => 'Surabaya', 'birth_date' => '1995-04-12', 'gender' => 'laki_laki', 'religion' => 'islam', 'blood_type' => 'AB',
            'family_card_number' => '3578010101010001', 'national_id_number' => '3578011204950002',
            'address' => 'Jl. Contoh No. 1', 'domicile_city' => 'Surabaya', 'id_card_city' => 'Lamongan',
            'marital_status' => 'menikah', 'last_education' => 's1', 'school_name' => 'Universitas X', 'major' => 'Informatika',
            'gpa' => 3.45, 'entry_year' => 2013, 'graduation_year' => 2017,
            'emergency_contacts' => ['ayah' => '0811-111', 'ibu' => '0811-222', 'saudara_1' => null, 'saudara_2' => null, 'teman' => '0811-555'],
            'level' => 'Senior', 'category' => 'sales_lapangan',
            'start_date' => '2026-01-05', 'position_start_date' => '2026-02-01',
            'contract_start_date' => '2026-01-05',
            'tax_number' => '3578011204950002', 'bank_name' => 'BCA', 'bank_account_number' => '1234567890', 'bank_account_holder' => 'Budi Santoso',
        ], $override));
    }

    public function test_owner_can_create_with_the_six_simple_fields(): void
    {
        $this->create()->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Karyawan berhasil ditambahkan.')
            ->assertSessionHas('credentials', fn (array $c) => $c['email'] === 'budi@damora.test' && $c['name'] === 'Budi Santoso' && strlen($c['password']) === 12);

        $account = DB::table('users')->where('email', 'budi@damora.test')->first();
        $this->assertSame('karyawan', $account->role);
        $this->assertSame('aktif', $account->status);
        $this->assertSame($this->company->id, $account->company_id);
        $this->assertTrue((bool) $account->must_change_password);
        $this->assertTrue(Hash::check(session('credentials')['password'], $account->password_hash));

        $row = $this->row();
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertSame($account->id, $row->user_id);
        $this->assertSame('aktif', $row->status);
        $this->assertSame('staf_kantor', $row->category);
        $this->assertSame(now('Asia/Jakarta')->toDateString(), substr((string) $row->start_date, 0, 10));
        $this->assertNull($row->photo_file_id);
        $this->assertSame('budi@damora.test', $row->email);

        $this->assertDatabaseHas('location_employees', ['location_id' => $this->office, 'employee_id' => $row->id, 'company_id' => $this->company->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $row->id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_password_typed_by_owner_is_used_and_not_shown_again(): void
    {
        $this->create(['password' => 'Rahasia#2026'])->assertSessionHasNoErrors()->assertSessionMissing('credentials');

        $account = DB::table('users')->where('email', 'budi@damora.test')->first();
        $this->assertTrue(Hash::check('Rahasia#2026', $account->password_hash));
        $this->assertTrue((bool) $account->must_change_password);
    }

    public function test_owner_can_create_with_all_detail_fields_photo_and_relations(): void
    {
        $status = $this->insertEmploymentStatus($this->company, 'Kontrak', true);
        $department = $this->insertDepartment($this->company);
        $division = $this->insertDivision($this->company);
        $position = $this->insertPosition($this->company);
        $schedule = $this->makeOffice($this->company, 'Reguler');

        $this->create($this->fullPayload([
            'employment_status_id' => $status, 'department_id' => $department, 'division_id' => $division,
            'position_id' => $position, 'work_schedule_id' => $schedule->id,
            'contract_end_date' => '2026-12-31',
            'photo' => UploadedFile::fake()->image('Foto Budi!!.png', 600, 600),
        ]))->assertSessionHasNoErrors();

        $row = $this->row();
        $this->assertSame('Surabaya', $row->birth_place);
        $this->assertSame('laki_laki', $row->gender);
        $this->assertSame('AB', $row->blood_type);
        $this->assertSame('menikah', $row->marital_status);
        $this->assertSame('s1', $row->last_education);
        $this->assertSame('sales_lapangan', $row->category);
        $this->assertSame('2026-01-05', substr((string) $row->start_date, 0, 10));
        $this->assertSame('2026-12-31', substr((string) $row->contract_end_date, 0, 10));
        $this->assertSame($status, (int) $row->employment_status_id);
        $this->assertSame($schedule->id, (int) $row->work_schedule_id);
        $this->assertSame('BCA', $row->bank_name);

        // Data sensitif terenkripsi di basis data, tetapi terbaca lewat model
        foreach (['national_id_number', 'family_card_number', 'tax_number', 'bank_account_number'] as $column) {
            $this->assertNotNull($row->{$column});
            $this->assertStringNotContainsString('3578011204950002', (string) $row->{$column});
        }
        $model = $this->model();
        $this->assertSame('3578011204950002', $model->national_id_number);
        $this->assertSame('1234567890', $model->bank_account_number);
        $this->assertSame(30, $model->age() >= 30 ? 30 : 0);

        $this->assertSame(['ayah' => '0811-111', 'ibu' => '0811-222', 'teman' => '0811-555'], $model->emergencyContactMap());

        $file = DB::table('files')->where('id', $row->photo_file_id)->first();
        $this->assertSame('face_reference', $file->purpose);
        $this->assertSame('image/jpeg', $file->mime_type);
        $this->assertMatchesRegularExpression('#^face-reference/\d+/[a-z0-9]{12}_foto-budi\.jpg$#', $file->storage_key);
        Storage::disk('local')->assertExists($file->storage_key);

        // Audit tidak memuat nomor sensitif
        $audit = json_encode(DB::table('audit_logs')->where('entity_type', 'Employee')->get());
        $this->assertStringNotContainsString('3578011204950002', $audit);
        $this->assertStringNotContainsString('1234567890', $audit);
    }

    public function test_required_fields_and_invalid_input_are_rejected(): void
    {
        $status = $this->insertEmploymentStatus($this->company, 'Tetap', false);
        $post = fn (array $override) => $this->create($override);

        $post(['full_name' => ''])->assertSessionHasErrors('full_name');
        $post(['email' => ''])->assertSessionHasErrors('email');
        $post(['email' => 'budi@gmai'])->assertSessionHasErrors('email');
        $post(['phone' => ''])->assertSessionHasErrors('phone');
        $post(['phone' => 'telepon'])->assertSessionHasErrors('phone');
        $post(['employee_code' => ''])->assertSessionHasErrors('employee_code');
        $post(['employee_code' => 'kode salah!'])->assertSessionHasErrors('employee_code');
        $post(['location_ids' => []])->assertSessionHasErrors('location_ids');
        $post(['password' => 'pendek'])->assertSessionHasErrors('password');
        $post(['birth_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('birth_date');
        $post(['gender' => 'x'])->assertSessionHasErrors('gender');
        $post(['religion' => 'x'])->assertSessionHasErrors('religion');
        $post(['blood_type' => 'C'])->assertSessionHasErrors('blood_type');
        $post(['marital_status' => 'x'])->assertSessionHasErrors('marital_status');
        $post(['last_education' => 'x'])->assertSessionHasErrors('last_education');
        $post(['family_card_number' => '123'])->assertSessionHasErrors('family_card_number');
        $post(['national_id_number' => 'abcdefghijklmnop'])->assertSessionHasErrors('national_id_number');
        $post(['tax_number' => '12'])->assertSessionHasErrors('tax_number');
        $post(['gpa' => 101])->assertSessionHasErrors('gpa');
        $post(['entry_year' => 1900])->assertSessionHasErrors('entry_year');
        $post(['entry_year' => 2017, 'graduation_year' => 2013])->assertSessionHasErrors('graduation_year');
        $post(['emergency_contacts' => ['kakek' => '0811']])->assertSessionHasErrors('emergency_contacts');
        $post(['emergency_contacts' => ['ayah' => 'abc']])->assertSessionHasErrors('emergency_contacts.ayah');
        $post(['bank_name' => 'Bank Tidak Ada'])->assertSessionHasErrors('bank_name');
        $post(['bank_account_number' => 'abc'])->assertSessionHasErrors('bank_account_number');
        $post(['category' => 'x'])->assertSessionHasErrors('category');
        $post(['level' => str_repeat('a', 51)])->assertSessionHasErrors('level');
        $post(['start_date' => '05/01/2026'])->assertSessionHasErrors('start_date');
        // tanggal berakhir kontrak: status tetap tidak memilikinya, tanpa status juga tidak boleh
        $post(['employment_status_id' => $status, 'contract_end_date' => '2026-12-31'])->assertSessionHasErrors('contract_end_date');
        $post(['contract_end_date' => '2026-12-31'])->assertSessionHasErrors('contract_end_date');

        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('users', 1); // hanya owner
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_contract_end_date_rules_with_a_contract_status(): void
    {
        $status = $this->insertEmploymentStatus($this->company, 'Kontrak', true);

        $this->create(['employment_status_id' => $status, 'contract_start_date' => '2026-06-01', 'contract_end_date' => '2026-05-01'])
            ->assertSessionHasErrors('contract_end_date');

        $this->create(['employment_status_id' => $status, 'contract_start_date' => '2026-06-01', 'contract_end_date' => '2026-12-01'])
            ->assertSessionHasNoErrors();
        // Tanggal berakhir tetap opsional
        $this->create(['employee_code' => 'K002', 'email' => 'dua@damora.test', 'employment_status_id' => $status])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('employees', 2);
    }

    public function test_duplicate_code_and_email_are_rejected_per_rules(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->insertEmployee($other, $otherOwner, 'K002', true);
        $existing = DB::table('employees')->where('employee_code', 'K001')->value('email');

        $this->create()->assertSessionHasErrors('employee_code');                                       // kode kembar di perusahaan sendiri
        $this->create(['employee_code' => 'K002', 'email' => 'baru@damora.test'])->assertSessionHasNoErrors(); // kode yang sama di perusahaan lain boleh
        $this->create(['employee_code' => 'K003', 'email' => strtoupper($existing)])->assertSessionHasErrors('email');
        $this->create(['employee_code' => 'K004', 'email' => 'owner@a.test'])->assertSessionHasErrors('email');
        $this->create(['employee_code' => 'K005', 'email' => 'owner@b.test'])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('employees', 3);
    }

    public function test_locations_must_exist_in_this_company_and_be_active(): void
    {
        $other = $this->createCompany('PT B');
        $foreign = $this->insertLocation($other, 'Milik B');
        $inactive = $this->insertLocation($this->company, 'Tutup', 'atur_lokasi', false);
        $flexible = $this->insertLocation($this->company, 'WFH', 'fleksibel');

        $this->create(['location_ids' => [$foreign]])->assertSessionHasErrors('location_ids.0');
        $this->create(['location_ids' => [999999]])->assertSessionHasErrors('location_ids.0');
        $this->create(['location_ids' => [$this->office, $this->office]])->assertSessionHasErrors('location_ids.1');
        $this->create(['location_ids' => [$inactive]])->assertSessionHasErrors('location_ids');
        $this->assertDatabaseCount('employees', 0);

        $this->create(['location_ids' => [$this->office, $flexible]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('location_employees')->count());
    }

    public function test_references_from_other_company_and_inactive_schedule_are_rejected(): void
    {
        $other = $this->createCompany('PT B');
        $inactiveShift = $this->makeOffice($this->company, 'Nonaktif', active: false);

        $this->create(['department_id' => $this->insertDepartment($other)])->assertSessionHasErrors('department_id');
        $this->create(['division_id' => $this->insertDivision($other)])->assertSessionHasErrors('division_id');
        $this->create(['position_id' => $this->insertPosition($other)])->assertSessionHasErrors('position_id');
        $this->create(['employment_status_id' => $this->insertEmploymentStatus($other)])->assertSessionHasErrors('employment_status_id');
        $this->create(['work_schedule_id' => $this->makeOffice($other, 'Milik B')->id])->assertSessionHasErrors('work_schedule_id');
        $this->create(['work_schedule_id' => $inactiveShift->id])->assertSessionHasErrors('work_schedule_id');

        $this->assertDatabaseCount('employees', 0);
    }

    public function test_invalid_photos_are_rejected_without_leaving_anything(): void
    {
        $post = fn ($photo) => $this->create(['photo' => $photo]);

        $post(UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'))->assertSessionHasErrors('photo');
        $post(UploadedFile::fake()->createWithContent('rusak.jpg', 'ini bukan gambar'))->assertSessionHasErrors('photo');
        $post(UploadedFile::fake()->image('kecil.jpg', 100, 100))->assertSessionHasErrors('photo');
        $post(UploadedFile::fake()->image('lebar.jpg', 5000, 300))->assertSessionHasErrors('photo');
        $post(UploadedFile::fake()->image('besar.jpg', 600, 600)->size(3000))->assertSessionHasErrors('photo');

        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_company_role_status_and_user_from_input_are_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->create(['company_id' => $other->id, 'role' => 'owner', 'status' => 'nonaktif', 'must_change_password' => false, 'user_id' => $this->owner->id, 'end_date' => '2020-01-01'])
            ->assertSessionHasNoErrors();

        $account = DB::table('users')->where('email', 'budi@damora.test')->first();
        $this->assertSame($this->company->id, $account->company_id);
        $this->assertSame('karyawan', $account->role);
        $this->assertTrue((bool) $account->must_change_password);

        $row = $this->row();
        $this->assertSame($this->company->id, $row->company_id);
        $this->assertSame($account->id, $row->user_id);
        $this->assertSame('aktif', $row->status);
        $this->assertNull($row->end_date);
    }

    public function test_failed_creation_leaves_no_account_record_or_file(): void
    {
        $this->partialMock(EmployeeRelationSync::class, fn ($mock) => $mock->shouldReceive('syncLocations')->andThrow(new RuntimeException('gagal sengaja')));
        $this->withoutExceptionHandling();

        try {
            $this->create(['photo' => UploadedFile::fake()->image('foto.jpg', 600, 600)]);
            $this->fail('Seharusnya melempar pengecualian.');
        } catch (RuntimeException $e) {
            $this->assertSame('gagal sengaja', $e->getMessage());
        }

        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('files', 0);
        $this->assertDatabaseMissing('users', ['email' => 'budi@damora.test']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $id = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('employees.index'))->assertForbidden();
        $this->actingAs($user)->post(route('employees.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->getJson(route('employees.show', $id))->assertForbidden();
        $this->actingAs($user)->getJson(route('employees.schedule', $id))->assertForbidden();
        $this->actingAs($user)->put(route('employees.update', $id), $this->payload())->assertForbidden();
        $this->actingAs($user)->patch(route('employees.status', $id), ['is_active' => false])->assertForbidden();
        $this->actingAs($user)->delete(route('employees.destroy', $id))->assertForbidden();
        $this->assertDatabaseHas('employees', ['id' => $id, 'status' => 'aktif']);

        auth()->logout();
        $this->get(route('employees.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_employee(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $id = $this->insertEmployee($other, $otherOwner, 'K001', true);

        $this->actingAs($this->owner)->getJson(route('employees.show', $id))->assertNotFound();
        $this->actingAs($this->owner)->getJson(route('employees.schedule', $id))->assertNotFound();
        $this->actingAs($this->owner)->put(route('employees.update', $id), $this->payload(['employee_code' => 'K777', 'email' => 'x@damora.test']))->assertNotFound();
        $this->actingAs($this->owner)->patch(route('employees.status', $id), ['is_active' => false])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('employees.destroy', $id))->assertNotFound();
        $this->actingAs($this->owner)->post(route('employees.password', $id))->assertNotFound();
        $this->actingAs($this->owner)->get(route('employees.photo', $id))->assertNotFound();

        $this->assertDatabaseHas('employees', ['id' => $id, 'status' => 'aktif']);
    }

    public function test_show_returns_full_decrypted_detail(): void
    {
        $this->create($this->fullPayload())->assertSessionHasNoErrors();
        $id = $this->row()->id;

        $this->actingAs($this->owner)->getJson(route('employees.show', $id))->assertOk()
            ->assertJsonPath('full_name', 'Budi Santoso')
            ->assertJsonPath('national_id_number', '3578011204950002')
            ->assertJsonPath('bank_account_number', '1234567890')
            ->assertJsonPath('birth_date', '1995-04-12')
            ->assertJsonPath('gpa', 3.45)
            ->assertJsonPath('location_ids', [$this->office])
            ->assertJsonPath('emergency_contacts.ayah', '0811-111')
            ->assertJsonPath('emergency_contacts.saudara_1', '')
            ->assertJsonPath('category', 'sales_lapangan')
            ->assertJsonMissingPath('company_id');
    }

    public function test_owner_can_update_everything_and_relations_with_audit(): void
    {
        $this->create()->assertSessionHasNoErrors();
        $id = $this->row()->id;
        $second = $this->insertLocation($this->company, 'Cabang');
        $status = $this->insertEmploymentStatus($this->company, 'Kontrak', true);
        $department = $this->insertDepartment($this->company);

        $this->change($id, $this->fullPayload([
            'full_name' => 'Nama Baru', 'email' => 'Baru@X.test', 'password' => 'Rahasia#2026',
            'location_ids' => [$second], 'employment_status_id' => $status, 'department_id' => $department,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $row = $this->row();
        $this->assertSame('Nama Baru', $row->full_name);
        $this->assertSame('baru@x.test', $row->email);
        $this->assertSame($department, (int) $row->department_id);
        $this->assertSame('1995-04-12', substr((string) $row->birth_date, 0, 10));

        $account = DB::table('users')->where('id', $row->user_id)->first();
        $this->assertSame('baru@x.test', $account->email);
        $this->assertTrue(Hash::check('Rahasia#2026', $account->password_hash));
        $this->assertTrue((bool) $account->must_change_password);

        $this->assertSame([$second], $this->model()->locationIds());
        $this->assertCount(3, $this->model()->emergencyContactMap());

        $log = DB::table('audit_logs')->where('entity_type', 'Employee')->where('entity_id', $id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('location_ids', $log->new_value);
        $this->assertStringNotContainsString('Rahasia#2026', json_encode(DB::table('audit_logs')->get()));

        // Kontak darurat dikosongkan lewat isian kosong
        $this->change($id, $this->fullPayload([
            'location_ids' => [$second], 'employment_status_id' => $status, 'department_id' => $department,
            'emergency_contacts' => ['ayah' => '', 'ibu' => '', 'saudara_1' => '', 'saudara_2' => '', 'teman' => ''],
        ]))->assertSessionHasNoErrors();
        $this->assertSame([], $this->model()->emergencyContactMap());
    }

    public function test_update_rules_for_code_email_and_contract(): void
    {
        $this->create()->assertSessionHasNoErrors();
        $id = $this->row()->id;
        $this->insertEmployee($this->company, $this->owner, 'K002', true);
        $taken = DB::table('employees')->where('employee_code', 'K002')->value('email');

        $this->change($id, ['employee_code' => 'K002'])->assertSessionHasErrors('employee_code');
        $this->change($id, ['email' => $taken])->assertSessionHasErrors('email');
        $this->change($id, ['contract_end_date' => '2026-12-31'])->assertSessionHasErrors('contract_end_date');
        $this->change($id, ['employee_code' => 'k001'])->assertSessionHasNoErrors(); // kode sendiri boleh dipakai ulang
    }

    public function test_unchanged_update_does_not_write_audit_and_keeps_start_date(): void
    {
        $this->create()->assertSessionHasNoErrors();
        $id = $this->row()->id;
        $start = $this->row()->start_date;

        $this->change($id)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $id, 'action' => 'ubah']);
        $this->assertSame($start, $this->row()->start_date); // tanggal bergabung tidak dikosongkan
    }

    public function test_replacing_and_removing_photo_keeps_old_file_scheduled_for_retention(): void
    {
        $this->create(['photo' => UploadedFile::fake()->image('lama.jpg', 600, 600)])->assertSessionHasNoErrors();
        $id = $this->row()->id;
        $oldId = (int) $this->row()->photo_file_id;

        $this->change($id, ['photo' => UploadedFile::fake()->image('baru.jpg', 600, 600)])->assertSessionHasNoErrors();

        $newId = (int) $this->row()->photo_file_id;
        $this->assertNotSame($oldId, $newId);
        $this->assertSame(now()->addMonths(Employee::PHOTO_RETENTION_MONTHS)->toDateString(), substr((string) DB::table('files')->where('id', $oldId)->value('retain_until'), 0, 10));
        Storage::disk('local')->assertExists(DB::table('files')->where('id', $newId)->value('storage_key'));

        $this->change($id, ['remove_photo' => true])->assertSessionHasNoErrors();
        $this->assertNull($this->row()->photo_file_id);
        $this->assertNotNull(DB::table('files')->where('id', $newId)->value('retain_until'));
    }

    public function test_deactivating_blocks_account_sets_end_date_and_reactivating_clears_it(): void
    {
        $id = $this->insertEmployee($this->company, $this->owner, 'K001', true);

        $this->actingAs($this->owner)->patch(route('employees.status', $id), ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('employees', ['id' => $id, 'status' => 'nonaktif', 'end_date' => now('Asia/Jakarta')->toDateString()]);
        $this->assertDatabaseHas('users', ['id' => DB::table('employees')->where('id', $id)->value('user_id'), 'status' => 'nonaktif']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $id, 'action' => 'nonaktifkan']);

        // Tanpa foto pun karyawan bisa diaktifkan kembali
        $this->actingAs($this->owner)->patch(route('employees.status', $id), ['is_active' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', ['id' => $id, 'status' => 'aktif', 'end_date' => null]);
    }

    public function test_only_inactive_employee_can_be_deleted_and_setup_data_goes_with_it(): void
    {
        $this->create($this->fullPayload(['photo' => UploadedFile::fake()->image('foto.jpg', 600, 600)]))->assertSessionHasNoErrors();
        $employee = $this->model();
        $id = $employee->id;
        $userId = $employee->user_id;
        $photoKey = DB::table('files')->where('id', $employee->photo_file_id)->value('storage_key');
        // $group = $this->makeGroup($this->company);
        // $this->addMember($group->id, $id);
        $this->insertEmployeeShift($this->company, $id, '2026-03-02', $this->makeShiftHours($this->company, 'Khusus')->id, $this->owner->id);
        $this->insertPayRate($this->company, $id, $this->owner->id, '2026-01-01');
        // $this->makeAssignment($this->company, $this->makeShift($this->company, 'Khusus'), $id, null, '2026-01-01');

        $this->actingAs($this->owner)->delete(route('employees.destroy', $id))->assertSessionHasErrors('employee');
        $this->assertDatabaseHas('employees', ['id' => $id]);

        $this->actingAs($this->owner)->patch(route('employees.status', $id), ['is_active' => false])->assertRedirect();
        $this->actingAs($this->owner)->delete(route('employees.destroy', $id))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('employees', ['id' => $id]);
        $this->assertDatabaseMissing('users', ['id' => $userId]);
        foreach (['location_employees', 'employee_pay_rates', 'employee_shifts', 'employee_emergency_contacts'] as $table) {
            $this->assertSame(0, DB::table($table)->where('employee_id', $id)->count(), $table);
        }
        $this->assertDatabaseMissing('files', ['storage_key' => $photoKey]);
        Storage::disk('local')->assertMissing($photoKey);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $id, 'action' => 'hapus']);
    }

    public function test_employee_with_history_cannot_be_deleted(): void
    {
        $id = $this->insertEmployee($this->company, $this->owner, 'K001', false);
        $this->placeEmployee($this->company, $this->office, $id, $this->owner->id);
        $this->insertAttendanceDay($this->company, $id, '2026-03-02', 'tepat_waktu');

        $this->actingAs($this->owner)->delete(route('employees.destroy', $id))->assertSessionHasErrors('employee');

        // Semua dibatalkan, termasuk penempatan kantor yang tadi dihapus di dalam transaksi
        $this->assertDatabaseHas('employees', ['id' => $id]);
        $this->assertDatabaseHas('location_employees', ['employee_id' => $id]);
    }

    public function test_reset_password_creates_new_temporary_password(): void
    {
        $id = $this->insertEmployee($this->company, $this->owner, 'K001', true);

        $this->actingAs($this->owner)->post(route('employees.password', $id))
            ->assertRedirect()->assertSessionHas('credentials', fn (array $c) => strlen($c['password']) === 12);

        $account = DB::table('users')->where('id', DB::table('employees')->where('id', $id)->value('user_id'))->first();
        $this->assertTrue(Hash::check(session('credentials')['password'], $account->password_hash));
        $this->assertTrue((bool) $account->must_change_password);
    }

    public function test_photo_is_served_only_to_owner_of_same_company(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->create(['photo' => UploadedFile::fake()->image('foto.jpg', 600, 600)])->assertSessionHasNoErrors();
        $id = $this->row()->id;

        $response = $this->actingAs($this->owner)->get(route('employees.photo', $id))->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $this->actingAs($otherOwner)->get(route('employees.photo', $id))->assertNotFound();
        $this->actingAs($this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test'))->get(route('employees.photo', $id))->assertForbidden();

        $withoutPhoto = $this->insertEmployee($this->company, $this->owner, 'K009', true);
        $this->actingAs($this->owner)->get(route('employees.photo', $withoutPhoto))->assertNotFound();
    }

    public function test_index_tabs_counts_filters_and_options(): void
    {
        $today = now('Asia/Jakarta');
        $contract = $this->insertEmploymentStatus($this->company, 'Kontrak', true);
        $old = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $fresh = $this->insertEmployee($this->company, $this->owner, 'K002', true);
        $ending = $this->insertEmployee($this->company, $this->owner, 'K003', true);
        $overdue = $this->insertEmployee($this->company, $this->owner, 'K004', true);
        $this->insertEmployee($this->company, $this->owner, 'K005', false);
        DB::table('employees')->where('id', $fresh)->update(['start_date' => $today->copy()->subDays(5)->toDateString()]);
        DB::table('employees')->where('id', $ending)->update(['employment_status_id' => $contract, 'contract_end_date' => $today->copy()->addDays(10)->toDateString()]);
        DB::table('employees')->where('id', $overdue)->update(['employment_status_id' => $contract, 'contract_end_date' => $today->copy()->subDays(3)->toDateString()]);

        $other = $this->createCompany('PT B');
        $this->insertEmployee($other, $this->createOwner($other, 'owner@b.test'), 'K001', true);

        $this->actingAs($this->owner)->get(route('employees.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('employees/index')
                ->has('employees.data', 4)
                ->where('employees.data.0.employee_code', 'K001')
                ->missing('employees.data.0.national_id_number')
                ->missing('employees.data.0.company_id')
                ->where('counts', ['aktif' => 4, 'nonaktif' => 1, 'baru' => 1, 'akan_berakhir' => 2])
                ->where('filters.tab', 'aktif')
                ->where('defaults.next_code', 'K006')
                ->has('options.banks')
                ->has('options.genders', 2)
                ->has('options.religions', 6)
                ->has('options.blood_types', 4)
                ->has('options.marital_statuses', 4)
                ->has('options.emergency_relationships', 5)
                ->has('options.employment_statuses', 1)
                ->where('options.employment_statuses.0.has_end_date', true)
                ->has('options.locations', 1));

        $codes = fn (array $query) => collect($this->actingAs($this->owner)->get(route('employees.index', $query))->viewData('page')['props']['employees']['data'])->pluck('employee_code')->sort()->values()->all();

        $this->assertSame(['K005'], $codes(['tab' => 'nonaktif']));
        $this->assertSame(['K002'], $codes(['tab' => 'baru']));
        $this->assertSame(['K003', 'K004'], $codes(['tab' => 'akan_berakhir']));
        $this->assertSame(['K003'], $codes(['search' => 'k003']));
        $this->assertSame(['K001', 'K002', 'K003', 'K004'], $codes(['tab' => 'tidak-dikenal'])); // tab asing kembali ke Aktif

        $states = collect($this->actingAs($this->owner)->get(route('employees.index', ['tab' => 'akan_berakhir']))->viewData('page')['props']['employees']['data'])->pluck('contract_state', 'employee_code');
        $this->assertSame('akan_berakhir', $states['K003']);
        $this->assertSame('berakhir', $states['K004']);
    }

    public function test_schedule_overview_shows_offices_and_the_schedule_by_type(): void
    {
        $officeHours = $this->makeOffice($this->company, 'Office Hour');
        $flexible = $this->insertLocation($this->company, 'WFH', 'fleksibel');
        $this->create(['location_ids' => [$this->office, $flexible], 'work_schedule_id' => $officeHours->id])->assertSessionHasNoErrors();
        $id = $this->row()->id;

        $this->actingAs($this->owner)->getJson(route('employees.schedule', $id))->assertOk()
            ->assertJsonPath('employee.full_name', 'Budi Santoso')
            ->assertJsonCount(2, 'locations')
            ->assertJsonPath('locations.0.name', 'Kantor Pusat')
            ->assertJsonPath('locations.0.gps_mode', 'atur_lokasi')
            ->assertJsonPath('locations.1.maps_url', null)
            ->assertJsonPath('schedule.type', 'office')
            ->assertJsonPath('regular.name', 'Office Hour')
            ->assertJsonPath('regular.work_days', 6)
            ->assertJsonPath('regular.total_label', '48j 0m')
            ->assertJsonCount(7, 'regular.days')
            ->assertJsonPath('regular.days.0.name', 'Senin')
            ->assertJsonPath('regular.days.0.start_time', '08:00')
            ->assertJsonPath('regular.days.6.is_work_day', false)
            ->assertJsonPath('shifts', []);

        // Karyawan shift: hanya jadwal dari hari ini ke depan; libur ditandai is_off
        $morning = $this->makeShiftHours($this->company, 'Pagi');
        $this->assignSchedule($id, $morning);
        $today = now('Asia/Jakarta');
        $this->insertEmployeeShift($this->company, $id, $today->copy()->subDays(5)->toDateString(), $morning->id, $this->owner->id);
        $this->insertEmployeeShift($this->company, $id, $today->copy()->addDays(2)->toDateString(), $morning->id, $this->owner->id);
        $this->insertEmployeeShift($this->company, $id, $today->copy()->addDays(3)->toDateString(), null, $this->owner->id);

        $this->actingAs($this->owner)->getJson(route('employees.schedule', $id))->assertOk()
            ->assertJsonPath('schedule.type', 'shift')
            ->assertJsonPath('regular', null)
            ->assertJsonCount(2, 'shifts')
            ->assertJsonPath('shifts.0.name', 'Pagi')
            ->assertJsonPath('shifts.0.start_time', '08:00')
            ->assertJsonPath('shifts.0.is_off', false)
            ->assertJsonPath('shifts.1.is_off', true);
    }

    public function test_database_rejects_invalid_profile_values(): void
    {
        $id = $this->insertEmployee($this->company, $this->owner, 'K001', true);

        foreach ([['gender', 'x'], ['religion', 'x'], ['blood_type', 'C'], ['marital_status', 'x'], ['last_education', 'x'], ['gpa', 101]] as [$column, $value]) {
            try {
                DB::transaction(fn () => DB::table('employees')->where('id', $id)->update([$column => $value]));
                $this->fail("Basis data seharusnya menolak {$column} = {$value}.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
