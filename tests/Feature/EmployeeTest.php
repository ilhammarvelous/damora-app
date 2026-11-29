<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Employee;
use App\Models\File;
use App\Models\User;
use App\Services\EmployeeCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use CreatesTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'full_name' => 'Budi Santoso',
            'email' => 'budi@damora.test',
            'phone' => '0812-0000-0001',
            'job_title' => 'Staf Administrasi',
            'category' => 'staf_kantor',
            'start_date' => '2026-01-05',
            'face_photo' => UploadedFile::fake()->image('Foto Budi!!.png', 600, 600),
        ], $override);
    }

    // private function createOwner(Company $company, string $email = 'owner@a.test'): User
    // {
    //     return $this->createUser($company, UserRole::OWNER, $email);
    // }

    // Karyawan langsung lewat basis data (tanpa melewati formulir)
    private function createEmployee(Company $company, User $uploader, string $code, string $email, bool $withFace = true): Employee
    {
        $account = $this->createUser($company, UserRole::EMPLOYEE, $email);

        $attributes = [
            'company_id' => $company->id,
            'user_id' => $account->id,
            'employee_code' => $code,
            'full_name' => 'Karyawan '.$code,
            'email' => $email,
            'category' => 'staf_kantor',
            'start_date' => '2020-01-01',
            'status' => $withFace ? 'aktif' : 'nonaktif',
            'end_date' => $withFace ? null : '2025-12-31',
        ];

        if ($withFace) {
            $file = new File();
            // $file->forceFill([
            //     'company_id' => $company->id,
            //     'purpose' => 'face_reference',
            //     'storage_key' => 'dummy/'.strtolower($code).'.jpg',
            //     'mime_type' => 'image/jpeg',
            //     'size_bytes' => 1024,
            //     'sha256' => hash('sha256', $code),
            //     'uploaded_by' => $uploader->id,
            //     'retain_until' => null,
            // ])->save();

            $file->forceFill([
                'company_id' => $company->id,
                'purpose' => 'face_reference',
                'storage_key' => "dummy/{$company->id}/".strtolower($code).'.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1024,
                'sha256' => hash('sha256', $company->id.'-'.$code),
                'uploaded_by' => $uploader->id,
                'retain_until' => null,
            ])->save();

            $attributes += [
                'face_photo_file_id' => $file->id,
                'face_embedding' => [0.1, 0.2, 0.3],
                'face_model_version' => 'uji-1',
                'face_enrolled_at' => now(),
                'face_enrolled_by' => $uploader->id,
            ];
        }

        $employee = new Employee();
        $employee->forceFill($attributes)->save();

        return $employee;
    }

    /** @return array<string, mixed> */
    private function updatePayload(Employee $employee, array $override = []): array
    {
        return array_merge([
            'employee_code' => $employee->employee_code,
            'full_name' => $employee->full_name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'job_title' => $employee->job_title,
            'category' => $employee->category->value,
            'start_date' => $employee->start_date->toDateString(),
        ], $override);
    }

    public function test_owner_can_create_employee_with_account_photo_and_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);

        $this->actingAs($owner)
            ->post(route('employees.store'), $this->payload(['email' => 'Budi@Damora.Test']))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('credentials', fn (array $c) => $c['email'] === 'budi@damora.test' && strlen($c['password']) === 12);

        $account = DB::table('users')->where('email', 'budi@damora.test')->first();
        $this->assertNotNull($account);
        $this->assertSame('karyawan', $account->role);
        $this->assertSame('aktif', $account->status);
        $this->assertTrue((bool) $account->must_change_password);
        $this->assertSame($company->id, $account->company_id);
        $this->assertTrue(Hash::check(session('credentials')['password'], $account->password_hash));

        $employee = DB::table('employees')->where('employee_code', 'K001')->first();
        $this->assertNotNull($employee);
        $this->assertSame($company->id, $employee->company_id);
        $this->assertSame($account->id, $employee->user_id);
        $this->assertSame('aktif', $employee->status);
        $this->assertSame($owner->id, $employee->face_enrolled_by);
        $this->assertNotNull($employee->face_photo_file_id);

        $file = DB::table('files')->where('id', $employee->face_photo_file_id)->first();
        $this->assertSame('face_reference', $file->purpose);
        $this->assertSame('image/jpeg', $file->mime_type);
        $this->assertSame($company->id, $file->company_id);
        $this->assertNull($file->retain_until);
        $this->assertMatchesRegularExpression('#^face-reference/\d+/[a-z0-9]{12}_foto-budi\.jpg$#', $file->storage_key);
        Storage::disk('local')->assertExists($file->storage_key);

        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $employee->id, 'action' => 'buat']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $employee->id, 'action' => 'daftar_wajah']);
    }

    public function test_photo_is_reencoded_as_smaller_jpeg(): void
    {
        $owner = $this->createOwner($this->createCompany('PT A'));

        $this->actingAs($owner)
            ->post(route('employees.store'), $this->payload(['face_photo' => UploadedFile::fake()->image('lebar.png', 2000, 1000)]))
            ->assertSessionHasNoErrors();

        $key = DB::table('files')->value('storage_key');
        $info = getimagesizefromstring(Storage::disk('local')->get($key));

        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame(1280, $info[0]);
        $this->assertSame(640, $info[1]);
    }

    public function test_embedding_is_encrypted_in_database(): void
    {
        $owner = $this->createOwner($this->createCompany('PT A'));

        $this->actingAs($owner)->post(route('employees.store'), $this->payload())->assertSessionHasNoErrors();

        $raw = (string) DB::table('employees')->value('face_embedding');
        $this->assertStringNotContainsString('[', $raw);
        $this->assertStringNotContainsString('0.', $raw);

        $employee = Employee::withoutGlobalScopes()->firstOrFail();
        $this->assertIsArray($employee->face_embedding);
        $this->assertCount(128, $employee->face_embedding);
    }

    public function test_employee_codes_are_generated_per_company_and_ignore_custom_codes(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');

        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['email' => 'a1@x.test']));
        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['email' => 'a2@x.test']));
        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['email' => 'a3@x.test', 'employee_code' => 'staf-a']));
        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['email' => 'a4@x.test']));
        $this->actingAs($ownerB)->post(route('employees.store'), $this->payload(['email' => 'b1@x.test']));

        $codes = fn (Company $company) => DB::table('employees')->where('company_id', $company->id)->orderBy('id')->pluck('employee_code')->all();

        $this->assertSame(['K001', 'K002', 'STAF-A', 'K003'], $codes($companyA));
        $this->assertSame(['K001'], $codes($companyB));
    }

    public function test_code_follows_highest_numbered_code(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $this->createEmployee($company, $owner, 'K010', 'lama@x.test');

        $this->actingAs($owner)->post(route('employees.store'), $this->payload());

        $this->assertDatabaseHas('employees', ['company_id' => $company->id, 'employee_code' => 'K011']);
    }

    public function test_duplicate_code_and_email_are_rejected(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $this->createEmployee($companyA, $ownerA, 'K001', 'ada@x.test');
        $this->createEmployee($companyB, $ownerB, 'K001', 'milik-b@x.test');

        // Kode yang sama di perusahaan lain boleh, di perusahaan sendiri tidak
        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['employee_code' => 'K001', 'email' => 'baru@x.test']))
            ->assertSessionHasErrors('employee_code');

        // Email unik di seluruh aplikasi, tanpa memandang huruf besar kecil atau perusahaan
        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['email' => 'ADA@x.test']))->assertSessionHasErrors('email');
        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['email' => 'milik-b@x.test']))->assertSessionHasErrors('email');
        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload(['email' => 'owner@a.test']))->assertSessionHasErrors('email');

        $this->assertDatabaseCount('employees', 2);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_invalid_input_is_rejected_without_leaving_files(): void
    {
        $owner = $this->createOwner($this->createCompany('PT A'));
        $post = fn (array $override) => $this->actingAs($owner)->post(route('employees.store'), $this->payload($override));

        $post(['full_name' => ''])->assertSessionHasErrors('full_name');
        $post(['email' => 'bukan-email'])->assertSessionHasErrors('email');
        $post(['category' => 'manajer'])->assertSessionHasErrors('category');
        $post(['phone' => 'telepon-abc'])->assertSessionHasErrors('phone');
        $post(['start_date' => '05/01/2026'])->assertSessionHasErrors('start_date');
        $post(['employee_code' => 'kode salah!'])->assertSessionHasErrors('employee_code');

        $post(['face_photo' => null])->assertSessionHasErrors('face_photo');
        $post(['face_photo' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf')])->assertSessionHasErrors('face_photo');
        $post(['face_photo' => UploadedFile::fake()->createWithContent('rusak.jpg', 'ini bukan gambar')])->assertSessionHasErrors('face_photo');
        $post(['face_photo' => UploadedFile::fake()->image('kecil.jpg', 100, 100)])->assertSessionHasErrors('face_photo');
        $post(['face_photo' => UploadedFile::fake()->image('lebar.jpg', 5000, 300)])->assertSessionHasErrors('face_photo');
        $post(['face_photo' => UploadedFile::fake()->image('besar.jpg', 600, 600)->size(3000)])->assertSessionHasErrors('face_photo');

        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('users', 1); // hanya owner
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_company_role_and_status_from_input_are_ignored(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $owner = $this->createOwner($companyA);

        $this->actingAs($owner)->post(route('employees.store'), $this->payload([
            'company_id' => $companyB->id, 'role' => 'owner', 'status' => 'nonaktif', 'must_change_password' => false, 'user_id' => $owner->id,
        ]))->assertSessionHasNoErrors();

        $account = DB::table('users')->where('email', 'budi@damora.test')->first();
        $this->assertSame($companyA->id, $account->company_id);
        $this->assertSame('karyawan', $account->role);
        $this->assertTrue((bool) $account->must_change_password);

        $employee = DB::table('employees')->where('user_id', $account->id)->first();
        $this->assertSame($companyA->id, $employee->company_id);
        $this->assertSame('aktif', $employee->status);
        $this->assertDatabaseMissing('employees', ['company_id' => $companyB->id]);
    }

    public function test_failed_creation_leaves_no_account_record_or_file(): void
    {
        $owner = $this->createOwner($this->createCompany('PT A'));

        // Gagal setelah berkas dan akun dibuat: semuanya harus dibatalkan dan dibersihkan
        $this->mock(EmployeeCodeGenerator::class, function ($mock) {
            $mock->shouldReceive('peek')->andReturn('K001');
            $mock->shouldReceive('next')->andThrow(new RuntimeException('gagal sengaja'));
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($owner)->post(route('employees.store'), $this->payload());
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
        $company = $this->createCompany('PT A');
        $employeeUser = $this->createUser($company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($employeeUser)->get(route('employees.index'))->assertForbidden();
        $this->actingAs($employeeUser)->post(route('employees.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('employees', 0);

        auth()->logout();
        $this->get(route('employees.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_employee(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $employeeA = $this->createEmployee($companyA, $ownerA, 'K001', 'a1@x.test');

        $this->actingAs($ownerB)->put(route('employees.update', $employeeA), $this->updatePayload($employeeA, ['full_name' => 'Dibajak']))->assertNotFound();
        $this->actingAs($ownerB)->patch(route('employees.status', $employeeA), ['is_active' => false])->assertNotFound();
        $this->actingAs($ownerB)->post(route('employees.face', $employeeA), ['face_photo' => UploadedFile::fake()->image('x.jpg', 600, 600)])->assertNotFound();
        $this->actingAs($ownerB)->post(route('employees.password', $employeeA))->assertNotFound();
        $this->actingAs($ownerB)->get(route('employees.photo', $employeeA))->assertNotFound();

        $this->assertDatabaseHas('employees', ['id' => $employeeA->id, 'full_name' => 'Karyawan K001', 'status' => 'aktif']);
    }

    public function test_owner_can_update_employee_and_login_email_follows(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'lama@x.test');

        $this->actingAs($owner)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, [
                'full_name' => 'Nama Baru', 'email' => 'Baru@X.test', 'category' => 'sales_lapangan', 'employee_code' => 'sales-01',
            ]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id, 'full_name' => 'Nama Baru', 'email' => 'baru@x.test', 'category' => 'sales_lapangan', 'employee_code' => 'SALES-01',
        ]);
        $this->assertDatabaseHas('users', ['id' => $employee->user_id, 'email' => 'baru@x.test']);

        $log = DB::table('audit_logs')->where('entity_type', 'Employee')->where('entity_id', $employee->id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('full_name', $log->new_value);
    }

    public function test_update_rejects_taken_email_and_code_but_allows_own_values(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $first = $this->createEmployee($company, $owner, 'K001', 'satu@x.test');
        $second = $this->createEmployee($company, $owner, 'K002', 'dua@x.test');

        $this->actingAs($owner)->put(route('employees.update', $second), $this->updatePayload($second, ['email' => 'satu@x.test']))->assertSessionHasErrors('email');
        $this->actingAs($owner)->put(route('employees.update', $second), $this->updatePayload($second, ['employee_code' => 'K001']))->assertSessionHasErrors('employee_code');
        $this->actingAs($owner)->put(route('employees.update', $second), $this->updatePayload($second))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', ['id' => $first->id, 'email' => 'satu@x.test']);
    }

    public function test_unchanged_update_does_not_write_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'a@x.test');

        $this->actingAs($owner)->put(route('employees.update', $employee), $this->updatePayload($employee))->assertRedirect();

        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $employee->id, 'action' => 'ubah']);
    }

    public function test_deactivating_blocks_account_sets_end_date_and_reactivating_clears_it(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'a@x.test');

        $this->actingAs($owner)->patch(route('employees.status', $employee), ['is_active' => false])->assertRedirect();

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'status' => 'nonaktif', 'end_date' => now('Asia/Jakarta')->toDateString()]);
        $this->assertDatabaseHas('users', ['id' => $employee->user_id, 'status' => 'nonaktif']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $employee->id, 'action' => 'nonaktifkan']);

        $this->actingAs($owner)->patch(route('employees.status', $employee), ['is_active' => true])->assertRedirect();

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'status' => 'aktif', 'end_date' => null]);
        $this->assertDatabaseHas('users', ['id' => $employee->user_id, 'status' => 'aktif']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $employee->id, 'action' => 'aktifkan']);
    }

    public function test_employee_without_face_photo_cannot_be_activated(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'a@x.test', withFace: false);

        $this->actingAs($owner)->patch(route('employees.status', $employee), ['is_active' => true])
            ->assertSessionHasErrors('is_active');

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'status' => 'nonaktif']);
    }

    public function test_replacing_face_keeps_old_file_scheduled_for_retention(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'a@x.test');
        $oldFileId = $employee->face_photo_file_id;
        $oldEmbedding = Employee::withoutGlobalScopes()->find($employee->id)->face_embedding;

        $this->actingAs($owner)
            ->post(route('employees.face', $employee), ['face_photo' => UploadedFile::fake()->image('baru.jpg', 600, 600)])
            ->assertRedirect()->assertSessionHasNoErrors();

        $fresh = Employee::withoutGlobalScopes()->find($employee->id);
        $this->assertNotSame($oldFileId, $fresh->face_photo_file_id);
        $this->assertNotSame($oldEmbedding, $fresh->face_embedding);
        $this->assertSame(128, count($fresh->face_embedding));

        $newKey = DB::table('files')->where('id', $fresh->face_photo_file_id)->value('storage_key');
        Storage::disk('local')->assertExists($newKey);

        // Foto lama tetap ada di basis data dan dijadwalkan terhapus 12 bulan lagi
        $old = DB::table('files')->where('id', $oldFileId)->first();
        $this->assertNotNull($old);
        $this->assertSame(now()->addMonths(Employee::FACE_RETENTION_MONTHS)->toDateString(), $old->retain_until);

        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Employee', 'entity_id' => $employee->id, 'action' => 'ganti_wajah']);
    }

    public function test_reset_password_creates_new_temporary_password(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'a@x.test');
        DB::table('users')->where('id', $employee->user_id)->update(['must_change_password' => false]);
        $oldHash = DB::table('users')->where('id', $employee->user_id)->value('password_hash');

        $this->actingAs($owner)->post(route('employees.password', $employee))
            ->assertRedirect()
            ->assertSessionHas('credentials', fn (array $c) => strlen($c['password']) === 12);

        $account = DB::table('users')->where('id', $employee->user_id)->first();
        $this->assertNotSame($oldHash, $account->password_hash);
        $this->assertTrue(Hash::check(session('credentials')['password'], $account->password_hash));
        $this->assertTrue((bool) $account->must_change_password);

        $log = DB::table('audit_logs')->where('entity_type', 'User')->where('entity_id', $employee->user_id)->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString(session('credentials')['password'], json_encode($log));
    }

    public function test_photo_is_served_only_to_owner_of_same_company(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');

        $this->actingAs($ownerA)->post(route('employees.store'), $this->payload())->assertSessionHasNoErrors();
        $employee = Employee::withoutGlobalScopes()->firstOrFail();

        $response = $this->actingAs($ownerA)->get(route('employees.photo', $employee))->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $this->actingAs($ownerB)->get(route('employees.photo', $employee))->assertNotFound();

        $employeeUser = $this->createUser($companyA, UserRole::EMPLOYEE, 'karyawan@a.test');
        $this->actingAs($employeeUser)->get(route('employees.photo', $employee))->assertForbidden();
    }

    public function test_photo_is_not_found_when_employee_has_no_face(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'a@x.test', withFace: false);

        $this->actingAs($owner)->get(route('employees.photo', $employee))->assertNotFound();
    }

    public function test_index_lists_only_own_company_and_never_exposes_face_data(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $this->createEmployee($companyA, $ownerA, 'K001', 'a1@x.test');
        $this->createEmployee($companyA, $ownerA, 'K002', 'a2@x.test');
        $this->createEmployee($companyB, $ownerB, 'K001', 'b1@x.test');

        $this->actingAs($ownerA)->get(route('employees.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('employees/index')
                ->has('employees.data', 2)
                ->where('employees.data.0.employee_code', 'K001')
                ->where('employees.data.0.has_face', true)
                ->missing('employees.data.0.face_embedding')
                ->missing('employees.data.0.company_id')
                ->missing('employees.data.0.storage_key')
                ->where('defaults.next_code', 'K003')
                ->has('categories', 2));

        $this->actingAs($ownerA)->get(route('employees.index', ['search' => 'K002']))
            ->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)->where('employees.data.0.employee_code', 'K002'));

        $this->actingAs($ownerA)->get(route('employees.index', ['status' => 'nonaktif']))
            ->assertInertia(fn (Assert $page) => $page->has('employees.data', 0));
    }

    public function test_incomplete_or_malformed_emails_are_rejected(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $employee = $this->createEmployee($company, $owner, 'K001', 'ada@x.test');

        $invalid = [
            'budi@gmai', 'budi@', '@gmail.com', 'budi gmail.com', 'budi@gmail',
            'budi@.com', 'budi@gmail..com', 'budi@gmail.c', 'budi@@gmail.com', 'budi@-gmail.com',
        ];

        foreach ($invalid as $email) {
            $this->actingAs($owner)->post(route('employees.store'), $this->payload(['email' => $email]))
                ->assertSessionHasErrors('email');

            $this->actingAs($owner)->put(route('employees.update', $employee), $this->updatePayload($employee, ['email' => $email]))
                ->assertSessionHasErrors('email');
        }

        $this->assertDatabaseCount('employees', 1);
        $this->assertDatabaseHas('users', ['id' => $employee->user_id, 'email' => 'ada@x.test']);

        // Email yang valid, termasuk subdomain, tanda plus, dan akhiran dua tingkat
        $this->actingAs($owner)
            ->post(route('employees.store'), $this->payload(['email' => 'Budi.Santoso+kantor@mail.perusahaan.co.id']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'budi.santoso+kantor@mail.perusahaan.co.id']);
    }
}
