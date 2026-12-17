<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesEmployeeReferences;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use CreatesEmployeeReferences;
    use CreatesTenants;
    use RefreshDatabase;

    private Company $company;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('PT A');
        $this->owner = $this->createOwner($this->company);
    }

    private function store(array $body)
    {
        return $this->actingAs($this->owner)->post(route('departments.store'), $body);
    }

    public function test_owner_can_create_with_audit(): void
    {
        $this->store(['name' => '  Keuangan   Pusat '])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Departemen berhasil ditambahkan.');

        $this->assertDatabaseHas('departments', ['company_id' => $this->company->id, 'name' => 'Keuangan Pusat']);
        $id = DB::table('departments')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Department', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_invalid_and_duplicate_names_are_rejected(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertDepartment($this->company, 'Keuangan');

        $this->store(['name' => ''])->assertSessionHasErrors('name');
        $this->store(['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
        $this->store(['name' => 'keuangan'])->assertSessionHasErrors('name'); // kembar tanpa memandang huruf besar kecil
        $this->assertDatabaseCount('departments', 1);

        // Perusahaan lain boleh memakai nama yang sama
        $this->actingAs($otherOwner)->post(route('departments.store'), ['name' => 'Keuangan'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('departments', 2);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->store(['name' => 'Uji', 'company_id' => $other->id])->assertRedirect();

        $this->assertDatabaseHas('departments', ['company_id' => $this->company->id, 'name' => 'Uji']);
        $this->assertDatabaseMissing('departments', ['company_id' => $other->id]);
    }

    public function test_owner_can_update_and_unchanged_update_is_not_audited(): void
    {
        $id = $this->insertDepartment($this->company, 'Nama Lama');
        $this->insertDepartment($this->company, 'Nama Lain');
        $url = route('departments.update', $id);

        $this->actingAs($this->owner)->put($url, ['name' => 'Nama Lama'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'Department', 'entity_id' => $id, 'action' => 'ubah']);

        $this->actingAs($this->owner)->put($url, ['name' => 'nama lain'])->assertSessionHasErrors('name');

        $this->actingAs($this->owner)->put($url, ['name' => 'Nama Baru'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('departments', ['id' => $id, 'name' => 'Nama Baru']);
        $log = DB::table('audit_logs')->where('entity_type', 'Department')->where('entity_id', $id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Nama Baru', $log->new_value);
    }

    public function test_unused_department_can_be_deleted_and_is_audited(): void
    {
        $id = $this->insertDepartment($this->company, 'Akan Dihapus');

        $this->actingAs($this->owner)->delete(route('departments.destroy', $id))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('departments', ['id' => $id]);
        $log = DB::table('audit_logs')->where('entity_type', 'Department')->where('entity_id', $id)->where('action', 'hapus')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Akan Dihapus', $log->old_value);
    }

    public function test_department_used_by_an_employee_cannot_be_deleted(): void
    {
        $id = $this->insertDepartment($this->company);
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->setEmployeeReference($employee, 'department_id', $id);

        $this->actingAs($this->owner)->delete(route('departments.destroy', $id))->assertSessionHasErrors('department');
        $this->assertDatabaseHas('departments', ['id' => $id]);

        $this->setEmployeeReference($employee, 'department_id', null);
        $this->actingAs($this->owner)->delete(route('departments.destroy', $id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('departments', ['id' => $id]);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $id = $this->insertDepartment($this->company, 'Milik A');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('departments.index'))->assertForbidden();
        $this->actingAs($user)->post(route('departments.store'), ['name' => 'Baru'])->assertForbidden();
        $this->actingAs($user)->put(route('departments.update', $id), ['name' => 'Ubah'])->assertForbidden();
        $this->actingAs($user)->delete(route('departments.destroy', $id))->assertForbidden();
        $this->assertDatabaseHas('departments', ['id' => $id, 'name' => 'Milik A']);

        auth()->logout();
        $this->get(route('departments.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_department(): void
    {
        $other = $this->createCompany('PT B');
        $id = $this->insertDepartment($other, 'Milik B');

        $this->actingAs($this->owner)->put(route('departments.update', $id), ['name' => 'Dibajak'])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('departments.destroy', $id))->assertNotFound();

        $this->assertDatabaseHas('departments', ['id' => $id, 'name' => 'Milik B']);
    }

    public function test_index_lists_own_company_sorted_with_counts_and_search(): void
    {
        $bravo = $this->insertDepartment($this->company, 'Bravo');
        $this->insertDepartment($this->company, 'Alpha');
        $this->insertDepartment($this->createCompany('PT B'), 'Milik B');
        $this->setEmployeeReference($this->insertEmployee($this->company, $this->owner, 'K001', true), 'department_id', $bravo);

        $this->actingAs($this->owner)->get(route('departments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('departments/index')
                ->has('departments.data', 2)
                ->where('departments.data.0.name', 'Alpha')
                ->where('departments.data.0.employees_count', 0)
                ->where('departments.data.0.can_delete', true)
                ->where('departments.data.1.name', 'Bravo')
                ->where('departments.data.1.employees_count', 1)
                ->where('departments.data.1.can_delete', false)
                ->whereType('departments.data.1.delete_blocked_reason', 'string')
                ->missing('departments.data.0.company_id'));

        $found = $this->actingAs($this->owner)->get(route('departments.index', ['search' => 'brav']))->viewData('page')['props']['departments']['data'];
        $this->assertCount(1, $found);
        $this->assertSame('Bravo', $found[0]['name']);
    }
}
