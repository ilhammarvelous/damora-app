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

class DivisionTest extends TestCase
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
        return $this->actingAs($this->owner)->post(route('divisions.store'), $body);
    }

    public function test_owner_can_create_with_audit(): void
    {
        $this->store(['name' => '  Operasional   Lapangan '])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Divisi berhasil ditambahkan.');

        $this->assertDatabaseHas('divisions', ['company_id' => $this->company->id, 'name' => 'Operasional Lapangan']);
        $id = DB::table('divisions')->value('id');
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Division', 'entity_id' => $id, 'action' => 'buat', 'actor_user_id' => $this->owner->id]);
    }

    public function test_invalid_and_duplicate_names_are_rejected(): void
    {
        $other = $this->createCompany('PT B');
        $otherOwner = $this->createOwner($other, 'owner@b.test');
        $this->insertDivision($this->company, 'Operasional');

        $this->store(['name' => ''])->assertSessionHasErrors('name');
        $this->store(['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
        $this->store(['name' => 'OPERASIONAL'])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('divisions', 1);

        $this->actingAs($otherOwner)->post(route('divisions.store'), ['name' => 'Operasional'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('divisions', 2);
    }

    public function test_company_id_from_input_is_ignored(): void
    {
        $other = $this->createCompany('PT B');

        $this->store(['name' => 'Uji', 'company_id' => $other->id])->assertRedirect();

        $this->assertDatabaseHas('divisions', ['company_id' => $this->company->id, 'name' => 'Uji']);
        $this->assertDatabaseMissing('divisions', ['company_id' => $other->id]);
    }

    public function test_owner_can_update_and_unchanged_update_is_not_audited(): void
    {
        $id = $this->insertDivision($this->company, 'Nama Lama');
        $this->insertDivision($this->company, 'Nama Lain');
        $url = route('divisions.update', $id);

        $this->actingAs($this->owner)->put($url, ['name' => 'Nama Lama'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['entity_type' => 'Division', 'entity_id' => $id, 'action' => 'ubah']);

        $this->actingAs($this->owner)->put($url, ['name' => 'nama lain'])->assertSessionHasErrors('name');

        $this->actingAs($this->owner)->put($url, ['name' => 'Nama Baru'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('divisions', ['id' => $id, 'name' => 'Nama Baru']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Division', 'entity_id' => $id, 'action' => 'ubah']);
    }

    public function test_unused_division_can_be_deleted_and_is_audited(): void
    {
        $id = $this->insertDivision($this->company, 'Akan Dihapus');

        $this->actingAs($this->owner)->delete(route('divisions.destroy', $id))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('divisions', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Division', 'entity_id' => $id, 'action' => 'hapus']);
    }

    public function test_division_used_by_an_employee_cannot_be_deleted(): void
    {
        $id = $this->insertDivision($this->company);
        $employee = $this->insertEmployee($this->company, $this->owner, 'K001', true);
        $this->setEmployeeReference($employee, 'division_id', $id);

        $this->actingAs($this->owner)->delete(route('divisions.destroy', $id))->assertSessionHasErrors('division');
        $this->assertDatabaseHas('divisions', ['id' => $id]);

        $this->setEmployeeReference($employee, 'division_id', null);
        $this->actingAs($this->owner)->delete(route('divisions.destroy', $id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('divisions', ['id' => $id]);
    }

    public function test_employee_role_and_guest_cannot_access(): void
    {
        $id = $this->insertDivision($this->company, 'Milik A');
        $user = $this->createUser($this->company, UserRole::EMPLOYEE, 'karyawan@a.test');

        $this->actingAs($user)->get(route('divisions.index'))->assertForbidden();
        $this->actingAs($user)->post(route('divisions.store'), ['name' => 'Baru'])->assertForbidden();
        $this->actingAs($user)->put(route('divisions.update', $id), ['name' => 'Ubah'])->assertForbidden();
        $this->actingAs($user)->delete(route('divisions.destroy', $id))->assertForbidden();
        $this->assertDatabaseHas('divisions', ['id' => $id, 'name' => 'Milik A']);

        auth()->logout();
        $this->get(route('divisions.index'))->assertRedirect();
    }

    public function test_owner_cannot_touch_other_company_division(): void
    {
        $other = $this->createCompany('PT B');
        $id = $this->insertDivision($other, 'Milik B');

        $this->actingAs($this->owner)->put(route('divisions.update', $id), ['name' => 'Dibajak'])->assertNotFound();
        $this->actingAs($this->owner)->delete(route('divisions.destroy', $id))->assertNotFound();

        $this->assertDatabaseHas('divisions', ['id' => $id, 'name' => 'Milik B']);
    }

    public function test_index_lists_own_company_sorted_with_counts_and_search(): void
    {
        $bravo = $this->insertDivision($this->company, 'Bravo');
        $this->insertDivision($this->company, 'Alpha');
        $this->insertDivision($this->createCompany('PT B'), 'Milik B');
        $this->setEmployeeReference($this->insertEmployee($this->company, $this->owner, 'K001', true), 'division_id', $bravo);

        $this->actingAs($this->owner)->get(route('divisions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('divisions/index')
                ->has('divisions.data', 2)
                ->where('divisions.data.0.name', 'Alpha')
                ->where('divisions.data.0.can_delete', true)
                ->where('divisions.data.1.name', 'Bravo')
                ->where('divisions.data.1.employees_count', 1)
                ->where('divisions.data.1.can_delete', false)
                ->missing('divisions.data.0.company_id'));

        $found = $this->actingAs($this->owner)->get(route('divisions.index', ['search' => 'brav']))->viewData('page')['props']['divisions']['data'];
        $this->assertCount(1, $found);
    }
}
