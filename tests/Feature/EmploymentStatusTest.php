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

class EmploymentStatusTest extends TestCase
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
        return $this->actingAs($this->owner)->post(route('employment-statuses.store'), $body);
    }

    public function test_owner_can_create_with_end_date_flag_and_audit(): void
    {
        $this->store(['name' => 'Karyawan Tetap', 'has_end_date' => false])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Status karyawan berhasil ditambahkan.');
        $this->store(['name' => 'Kontrak', 'has_end_date' => true])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employment_statuses', ['company_id' => $this->company->id, 'name' => 'Karyawan Tetap', 'has_end_date' => false]);
        $this->assertDatabaseHas('employment_statuses', ['company_id' => $this->company->id, 'name' => 'Kontrak', 'has_end_date' => true]);
        $id = DB::table('employment_statuses')->where('name', 'Kontrak')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmploymentStatus', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_end_date_flag_is_required_and_must_be_boolean(): void
    {
        $this->store(['name' => 'Tetap'])->assertSessionHasErrors('has_end_date');
        $this->store(['name' => 'Tetap', 'has_end_date' => 'mungkin'])->assertSessionHasErrors('has_end_date');

        $this->assertDatabaseCount('employment_statuses', 0);
    }

    public function test_invalid_and_duplicate_names_are_rejected(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertEmploymentStatus($this->company, 'Kontrak');

        $this->store(['name' => '', 'has_end_date' => true])->assertSessionHasErrors('name');
        $this->store(['name' => str_repeat('a', 101), 'has_end_date' => true])->assertSessionHasErrors('name');
        $this->store(['name' => 'kontrak', 'has_end_date' => true])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('employment_statuses', 1);

        $this->actingAs($otherOwner)->post(route('employment-statuses.store'), ['name' => 'Kontrak', 'has_end_date' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('employment_statuses', 2);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->store(['name' => 'Uji', 'has_end_date' => false, 'company_id' => $other->id])->assertRedirect();

        $this->assertDatabaseHas('employment_statuses', ['company_id' => $this->company->id, 'name' => 'Uji']);
        $this->assertDatabaseMissing('employment_statuses', ['company_id' => $other->id]);
    }

    public function test_owner_can_update_flag_with_audit_and_unchanged_update_is_not_audited(): void
    {
        $id = $this->insertEmploymentStatus($this->company, 'Karyawan Tetap', false);
        $url = route('employment-statuses.update', $id);

        $this->actingAs($this->owner)->put($url, ['name' => 'Karyawan Tetap', 'has_end_date' => false])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'EmploymentStatus', 'entity_id' => $id, 'action' => 'ubah']);

        $this->actingAs($this->owner)->put($url, ['name' => 'Karyawan Tetap', 'has_end_date' => true])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employment_statuses', ['id' => $id, 'has_end_date' => true]);
        $log = DB::table('audit_logs')->where('entity_type', 'EmploymentStatus')->where('entity_id', $id)->where('action', 'ubah')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('has_end_date', $log->new_value);
    }

    public function test_unused_status_can_be_deleted_but_used_one_cannot(): void
    {
        $free = $this->insertEmploymentStatus($this->company, 'Magang');
        $used = $this->insertEmploymentStatus($this->company, 'Kontrak');
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->setEmployeeReference($employee, 'employment_status_id', $used);

        $this->actingAs($this->owner)->delete(route('employment-statuses.destroy', $free))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('employment_statuses', ['id' => $free]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'EmploymentStatus', 'entity_id' => $free, 'action' => 'hapus']);

        $this->actingAs($this->owner)->delete(route('employment-statuses.destroy', $used))->assertSessionHasErrors('employment_status');
        $this->assertDatabaseHas('employment_statuses', ['id' => $used]);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $id = $this->insertEmploymentStatus($this->company, 'Milik A');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');
        $body = ['name' => 'Ubah', 'has_end_date' => true];

        $this->actingAs($user)->get(route('employment-statuses.index'))->assertForbidden();
        $this->actingAs($user)->post(route('employment-statuses.store'), $body)->assertForbidden();
        $this->actingAs($user)->put(route('employment-statuses.update', $id), $body)->assertForbidden();
        $this->actingAs($user)->delete(route('employment-statuses.destroy', $id))->assertForbidden();
        $this->assertDatabaseHas('employment_statuses', ['id' => $id, 'name' => 'Milik A']);

        auth()->logout();
        $this->get(route('employment-statuses.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_status(): void
    {
        $other = $this->createCompany('PT B');
        $id = $this->insertEmploymentStatus($other, 'Milik B');

        $this->actingAs($this->owner)->put(route('employment-statuses.update', $id), ['name' => 'Dibajak', 'has_end_date' => true])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('employment-statuses.destroy', $id))->assertNotFound();

        $this->assertDatabaseHas('employment_statuses', ['id' => $id, 'name' => 'Milik B']);
    }

    public function test_index_lists_own_company_with_flag_counts_and_search(): void
    {
        $contract = $this->insertEmploymentStatus($this->company, 'Kontrak', true);
        $this->insertEmploymentStatus($this->company, 'Karyawan Tetap', false);
        $this->insertEmploymentStatus($this->createCompany('PT B'), 'Milik B');
        $this->setEmployeeReference($this->insertEmployee($this->company, $this->owner, 'K001', true), 'employment_status_id', $contract);

        $this->actingAs($this->owner)->get(route('employment-statuses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('employment-statuses/index')
                ->has('employmentStatuses.data', 2)
                ->where('employmentStatuses.data.0.name', 'Karyawan Tetap')
                ->where('employmentStatuses.data.0.has_end_date', false)
                ->where('employmentStatuses.data.0.can_delete', true)
                ->where('employmentStatuses.data.1.name', 'Kontrak')
                ->where('employmentStatuses.data.1.has_end_date', true)
                ->where('employmentStatuses.data.1.employees_count', 1)
                ->where('employmentStatuses.data.1.can_delete', false)
                ->missing('employmentStatuses.data.0.company_id'));

        $found = $this->actingAs($this->owner)->get(route('employment-statuses.index', ['search' => 'kontr']))->viewData('page')['props']['employmentStatuses']['data'];
        $this->assertCount(1, $found);
    }
}
