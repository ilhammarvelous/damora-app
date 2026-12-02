<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesLeaves;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LeaveTypeTest extends TestCase
{
    use CreatesLeaves;
    use CreatesTenants;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Izin Khusus',
            'category' => 'izin',
            'counts_toward_quota' => true,
            'monthly_quota_days' => 3,
            'is_paid' => true,
            'requires_attachment' => false,
        ], $override);
    }

    public function test_owner_can_create_leave_type_with_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);

        $this->actingAs($owner)->post(route('leave-types.store'), $this->payload(['name' => '  Izin   Khusus ']))
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', 'Jenis izin berhasil ditambahkan.');

        $this->assertDatabaseHas('leave_types', [
            'company_id' => $company->id, 'name' => 'Izin Khusus', 'category' => 'izin',
            'counts_toward_quota' => true, 'monthly_quota_days' => '3.0', 'is_active' => true,
        ]);
        $id = DB::table('leave_types')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveType', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $owner->id]);
    }

    public function test_type_without_quota_and_company_id_from_input(): void
    {
        $company = $this->createCompany('PT A');
        $other = $this->createCompany('PT B');
        $owner = $this->createOwner($company);

        $this->actingAs($owner)->post(route('leave-types.store'), $this->payload([
            'name' => 'Sakit', 'category' => 'sakit', 'counts_toward_quota' => false, 'monthly_quota_days' => null,
            'requires_attachment' => true, 'company_id' => $other->id, 'is_active' => false,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leave_types', [
            'company_id' => $company->id, 'name' => 'Sakit', 'counts_toward_quota' => false,
            'monthly_quota_days' => null, 'requires_attachment' => true, 'is_active' => true,
        ]);
        $this->assertDatabaseMissing('leave_types', ['company_id' => $other->id]);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $this->makeLeaveType($company, 'Izin', 'izin', 3.0);
        $post = fn (array $override) => $this->actingAs($owner)->post(route('leave-types.store'), $this->payload($override));

        $post(['name' => ''])->assertSessionHasErrors('name');
        $post(['name' => str_repeat('a', 61)])->assertSessionHasErrors('name');
        $post(['name' => 'izin'])->assertSessionHasErrors('name'); // nama kembar tanpa memandang huruf besar kecil
        $post(['category' => 'libur'])->assertSessionHasErrors('category');
        $post(['counts_toward_quota' => true, 'monthly_quota_days' => null])->assertSessionHasErrors('monthly_quota_days');
        $post(['counts_toward_quota' => false, 'monthly_quota_days' => 2])->assertSessionHasErrors('monthly_quota_days');
        $post(['monthly_quota_days' => 31.5])->assertSessionHasErrors('monthly_quota_days');
        $post(['monthly_quota_days' => -1])->assertSessionHasErrors('monthly_quota_days');
        $post(['monthly_quota_days' => 2.3])->assertSessionHasErrors('monthly_quota_days');
        $post(['is_paid' => null])->assertSessionHasErrors('is_paid');

        $this->assertDatabaseCount('leave_types', 1);
    }

    public function test_name_is_unique_per_company_only(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $this->makeLeaveType($companyA, 'Izin', 'izin', 3.0);

        $this->actingAs($ownerB)->post(route('leave-types.store'), $this->payload(['name' => 'Izin']))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('leave_types', 2);
    }

    public function test_owner_can_update_and_unchanged_update_is_not_audited(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $type = $this->makeLeaveType($company, 'Izin', 'izin', 3.0);
        $this->makeLeaveType($company, 'Sakit', 'sakit', null);

        $same = $this->payload(['name' => 'Izin', 'monthly_quota_days' => 3]);
        $this->actingAs($owner)->put(route('leave-types.update', $type), $same)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $type->id, 'entity_type' => 'LeaveType', 'action' => 'ubah']);

        $this->actingAs($owner)->put(route('leave-types.update', $type), $this->payload(['name' => 'Sakit']))->assertSessionHasErrors('name');

        $this->actingAs($owner)->put(route('leave-types.update', $type), $this->payload([
            'name' => 'Izin Pribadi', 'monthly_quota_days' => 4.5, 'requires_attachment' => true,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leave_types', ['id' => $type->id, 'name' => 'Izin Pribadi', 'monthly_quota_days' => '4.5', 'requires_attachment' => true]);
        $log = DB::table('audit_logs')->where('entity_type', 'LeaveType')->where('entity_id', $type->id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Izin Pribadi', $log->new_value);

        // Tidak lagi dihitung ke kuota
        $this->actingAs($owner)->put(route('leave-types.update', $type), $this->payload([
            'name' => 'Izin Pribadi', 'counts_toward_quota' => false, 'monthly_quota_days' => null,
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leave_types', ['id' => $type->id, 'counts_toward_quota' => false, 'monthly_quota_days' => null]);
    }

    public function test_owner_can_deactivate_and_reactivate_with_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $type = $this->makeLeaveType($company);

        $this->actingAs($owner)->patch(route('leave-types.status', $type), ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('leave_types', ['id' => $type->id, 'is_active' => false]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveType', 'entity_id' => $type->id, 'action' => 'nonaktifkan']);

        $this->actingAs($owner)->patch(route('leave-types.status', $type), ['is_active' => true])->assertRedirect();
        $this->assertDatabaseHas('leave_types', ['id' => $type->id, 'is_active' => true]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'LeaveType', 'entity_id' => $type->id, 'action' => 'aktifkan']);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $company = $this->createCompany('PT A');
        $employee = $this->createUser($company, UserRole::EMPLOYEE, 'karyawan@a.test');
        $type = $this->makeLeaveType($company);

        $this->actingAs($employee)->get(route('leave-types.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('leave-types.store'), $this->payload())->assertForbidden();
        $this->actingAs($employee)->put(route('leave-types.update', $type), $this->payload())->assertForbidden();
        $this->actingAs($employee)->patch(route('leave-types.status', $type), ['is_active' => false])->assertForbidden();
        $this->assertDatabaseCount('leave_types', 1);

        auth()->logout();
        $this->get(route('leave-types.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_type(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $typeA = $this->makeLeaveType($companyA, 'Milik A');

        $this->actingAs($ownerB)->put(route('leave-types.update', $typeA), $this->payload(['name' => 'Dibajak']))->assertNotFound();
        $this->actingAs($ownerB)->patch(route('leave-types.status', $typeA), ['is_active' => false])->assertNotFound();

        $this->assertDatabaseHas('leave_types', ['id' => $typeA->id, 'name' => 'Milik A', 'is_active' => true]);
    }

    public function test_index_lists_only_own_company_with_usage_counts(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $izin = $this->makeLeaveType($companyA, 'Izin', 'izin', 3.0);
        $this->makeLeaveType($companyA, 'Cuti Lama', 'cuti', null, active: false);
        $this->makeLeaveType($companyB, 'Milik B');
        $employee = $this->insertEmployee($companyA, $ownerA, 'K001', active: true);
        $this->insertLeave($companyA, $employee, $izin->id, '2030-04-29', '2030-04-30', 'menunggu', $ownerA->id);

        $this->actingAs($ownerA)->get(route('leave-types.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('leave-types/index', false)
                ->has('leaveTypes', 2)
                ->where('leaveTypes.0.name', 'Izin') // yang aktif lebih dulu
                ->where('leaveTypes.0.monthly_quota_days', 3)
                ->where('leaveTypes.0.requests_count', 1)
                ->where('leaveTypes.0.category_label', 'Izin')
                ->where('leaveTypes.1.is_active', false)
                ->missing('leaveTypes.0.company_id')
                ->has('categories', 3));
    }
}
