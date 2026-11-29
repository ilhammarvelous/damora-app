<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\EmployeeGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class EmployeeGroupTest extends TestCase
{
    use CreatesTenants;
    use RefreshDatabase;

    private function group(Company $company, string $name = 'Gudang'): EmployeeGroup
    {
        $group = new EmployeeGroup();
        $group->forceFill(['company_id' => $company->id, 'name' => $name])->save();

        return $group;
    }

    private function members(EmployeeGroup $group): array
    {
        return DB::table('employee_group_members')->where('group_id', $group->id)->orderBy('employee_id')->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_owner_can_create_group_with_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);

        $this->actingAs($owner)->post(route('employee-groups.store'), ['name' => '  Tim   Gudang '])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employee_groups', ['company_id' => $company->id, 'name' => 'Tim Gudang']);
        $id = DB::table('employee_groups')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeeGroup', 'entity_id' => $id, 'action' => 'buat']);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $owner = $this->createOwner($companyA);

        $this->actingAs($owner)->post(route('employee-groups.store'), ['name' => 'Gudang', 'company_id' => $companyB->id])->assertRedirect();

        $this->assertDatabaseHas('employee_groups', ['company_id' => $companyA->id, 'name' => 'Gudang']);
        $this->assertDatabaseMissing('employee_groups', ['company_id' => $companyB->id]);
    }

    public function test_name_is_unique_per_company_ignoring_case(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');

        $this->actingAs($ownerA)->post(route('employee-groups.store'), ['name' => 'Gudang'])->assertSessionHasNoErrors();
        $this->actingAs($ownerA)->post(route('employee-groups.store'), ['name' => 'gudang'])->assertSessionHasErrors('name');
        $this->actingAs($ownerB)->post(route('employee-groups.store'), ['name' => 'Gudang'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('employee_groups', 2);
    }

    public function test_invalid_name_is_rejected(): void
    {
        $owner = $this->createOwner($this->createCompany('PT A'));

        $this->actingAs($owner)->post(route('employee-groups.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($owner)->post(route('employee-groups.store'), ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');

        $this->assertDatabaseCount('employee_groups', 0);
    }

    public function test_owner_can_rename_group_and_unchanged_update_is_not_audited(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $group = $this->group($company, 'Gudang');
        $this->group($company, 'Toko');

        $this->actingAs($owner)->put(route('employee-groups.update', $group), ['name' => 'Gudang'])->assertRedirect();
        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $group->id, 'action' => 'ubah']);

        $this->actingAs($owner)->put(route('employee-groups.update', $group), ['name' => 'Toko'])->assertSessionHasErrors('name');

        $this->actingAs($owner)->put(route('employee-groups.update', $group), ['name' => 'Gudang Utama'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employee_groups', ['id' => $group->id, 'name' => 'Gudang Utama']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeeGroup', 'entity_id' => $group->id, 'action' => 'ubah']);
    }

    public function test_empty_group_can_be_deleted_and_is_audited(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $group = $this->group($company);

        $this->actingAs($owner)->delete(route('employee-groups.destroy', $group))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('employee_groups', ['id' => $group->id]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeeGroup', 'entity_id' => $group->id, 'action' => 'hapus']);
    }

    public function test_group_with_members_or_assignments_cannot_be_deleted(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);

        $withMember = $this->group($company, 'Punya Anggota');
        $employee = $this->insertEmployee($company, $owner, 'K001', active: true);
        $this->actingAs($owner)->put(route('employee-groups.members', $withMember), ['employee_ids' => [$employee]])->assertSessionHasNoErrors();

        $this->actingAs($owner)->delete(route('employee-groups.destroy', $withMember))->assertSessionHasErrors('group');
        $this->assertDatabaseHas('employee_groups', ['id' => $withMember->id]);

        $withAssignment = $this->group($company, 'Pernah Dipakai');
        $schedule = DB::table('work_schedules')->insertGetId([
            'company_id' => $company->id, 'name' => 'Shift', 'clock_in_time' => '08:00:00', 'clock_out_time' => '16:00:00',
            'crosses_midnight' => false, 'is_default' => false, 'is_active' => true,
        ]);
        DB::table('schedule_assignments')->insert([
            'company_id' => $company->id, 'schedule_id' => $schedule, 'group_id' => $withAssignment->id,
            'effective_from' => '2020-01-01', 'effective_until' => '2020-12-31', // sudah berakhir pun tetap menahan penghapusan
        ]);

        $this->actingAs($owner)->delete(route('employee-groups.destroy', $withAssignment))->assertSessionHasErrors('group');
        $this->assertDatabaseHas('employee_groups', ['id' => $withAssignment->id]);
    }

    public function test_owner_can_add_and_remove_members_with_audit(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $group = $this->group($company);
        $e1 = $this->insertEmployee($company, $owner, 'K001', active: true);
        $e2 = $this->insertEmployee($company, $owner, 'K002', active: true);
        $e3 = $this->insertEmployee($company, $owner, 'K003', active: true);

        $this->actingAs($owner)->put(route('employee-groups.members', $group), ['employee_ids' => [$e1, $e2]])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([$e1, $e2], $this->members($group));
        $this->assertDatabaseHas('employee_group_members', [
            'group_id' => $group->id, 'employee_id' => $e1, 'joined_on' => now('Asia/Jakarta')->toDateString(),
        ]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmployeeGroup', 'entity_id' => $group->id, 'action' => 'ubah']);

        // Keluarkan e1, tambah e3; e2 tetap
        $this->actingAs($owner)->put(route('employee-groups.members', $group), ['employee_ids' => [$e2, $e3]])->assertSessionHasNoErrors();
        $this->assertSame([$e2, $e3], $this->members($group));

        // Daftar yang sama: tidak ada perubahan dan tidak ada catatan audit baru
        $auditCount = DB::table('audit_logs')->where('entity_id', $group->id)->count();
        $this->actingAs($owner)->put(route('employee-groups.members', $group), ['employee_ids' => [$e3, $e2]])->assertSessionHasNoErrors();
        $this->assertSame($auditCount, DB::table('audit_logs')->where('entity_id', $group->id)->count());

        // Daftar kosong mengeluarkan semua anggota
        $this->actingAs($owner)->put(route('employee-groups.members', $group), ['employee_ids' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $this->members($group));
    }

    public function test_member_from_other_company_or_unknown_id_is_rejected(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $group = $this->group($companyA);
        $mine = $this->insertEmployee($companyA, $ownerA, 'K001', active: true);
        $other = $this->insertEmployee($companyB, $ownerB, 'K001', active: true);

        $this->actingAs($ownerA)->put(route('employee-groups.members', $group), ['employee_ids' => [$mine, $other]])
            ->assertSessionHasErrors('employee_ids');
        $this->actingAs($ownerA)->put(route('employee-groups.members', $group), ['employee_ids' => [999999]])
            ->assertSessionHasErrors('employee_ids');
        $this->actingAs($ownerA)->put(route('employee-groups.members', $group), ['employee_ids' => [$mine, $mine]])
            ->assertSessionHasErrors('employee_ids.1');

        $this->assertSame([], $this->members($group));
    }

    public function test_inactive_employee_cannot_be_added_but_existing_inactive_member_can_stay(): void
    {
        $company = $this->createCompany('PT A');
        $owner = $this->createOwner($company);
        $group = $this->group($company);
        $active = $this->insertEmployee($company, $owner, 'K001', active: true);
        $inactive = $this->insertEmployee($company, $owner, 'K002', active: false);
        $another = $this->insertEmployee($company, $owner, 'K003', active: true);

        $this->actingAs($owner)->put(route('employee-groups.members', $group), ['employee_ids' => [$active, $inactive]])
            ->assertSessionHasErrors('employee_ids');
        $this->assertSame([], $this->members($group));

        // Karyawan yang sudah menjadi anggota lalu dinonaktifkan tetap boleh berada di kelompok
        $this->actingAs($owner)->put(route('employee-groups.members', $group), ['employee_ids' => [$active]])->assertSessionHasNoErrors();
        DB::table('employees')->where('id', $active)->update(['status' => 'nonaktif']);

        $this->actingAs($owner)->put(route('employee-groups.members', $group), ['employee_ids' => [$active, $another]])->assertSessionHasNoErrors();
        $this->assertSame([$active, $another], $this->members($group));
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $company = $this->createCompany('PT A');
        $employee = $this->createUser($company, UserRole::EMPLOYEE, 'karyawan@a.test');
        $group = $this->group($company);

        $this->actingAs($employee)->get(route('employee-groups.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('employee-groups.store'), ['name' => 'Baru'])->assertForbidden();
        $this->actingAs($employee)->put(route('employee-groups.update', $group), ['name' => 'X'])->assertForbidden();
        $this->actingAs($employee)->put(route('employee-groups.members', $group), ['employee_ids' => []])->assertForbidden();
        $this->actingAs($employee)->delete(route('employee-groups.destroy', $group))->assertForbidden();
        $this->assertDatabaseCount('employee_groups', 1);

        auth()->logout();
        $this->get(route('employee-groups.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_group(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');
        $groupA = $this->group($companyA, 'Milik A');

        $this->actingAs($ownerB)->put(route('employee-groups.update', $groupA), ['name' => 'Dibajak'])->assertNotFound();
        $this->actingAs($ownerB)->put(route('employee-groups.members', $groupA), ['employee_ids' => []])->assertNotFound();
        $this->actingAs($ownerB)->delete(route('employee-groups.destroy', $groupA))->assertNotFound();

        $this->assertDatabaseHas('employee_groups', ['id' => $groupA->id, 'name' => 'Milik A']);
    }

    public function test_index_lists_only_own_company_with_counts_and_options(): void
    {
        $companyA = $this->createCompany('PT A');
        $companyB = $this->createCompany('PT B');
        $ownerA = $this->createOwner($companyA, 'owner@a.test');
        $ownerB = $this->createOwner($companyB, 'owner@b.test');

        $gudang = $this->group($companyA, 'Gudang');
        $this->group($companyA, 'Toko');
        $this->group($companyB, 'Milik B');
        $e1 = $this->insertEmployee($companyA, $ownerA, 'K001', active: true);
        $e2 = $this->insertEmployee($companyA, $ownerA, 'K002', active: true);
        $this->insertEmployee($companyB, $ownerB, 'K001', active: true);

        $this->actingAs($ownerA)->put(route('employee-groups.members', $gudang), ['employee_ids' => [$e1, $e2]])->assertSessionHasNoErrors();

        $this->actingAs($ownerA)->get(route('employee-groups.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('employee-groups/index', false)
                ->has('groups.data', 2)
                ->where('groups.data.0.name', 'Gudang')
                ->where('groups.data.0.members_count', 2)
                ->where('groups.data.0.member_ids', [$e1, $e2])
                ->where('groups.data.0.can_delete', false)
                ->where('groups.data.1.name', 'Toko')
                ->where('groups.data.1.members_count', 0)
                ->where('groups.data.1.can_delete', true)
                ->has('employeeOptions', 2)
                ->where('employeeOptions.0.employee_code', 'K001')
                ->where('employeeOptions.0.is_active', true)
                ->missing('employeeOptions.0.company_id'));

        $this->actingAs($ownerA)->get(route('employee-groups.index', ['search' => 'tok']))
            ->assertInertia(fn (Assert $page) => $page->component('employee-groups/index', false)->has('groups.data', 1)->where('groups.data.0.name', 'Toko'));
    }
}
